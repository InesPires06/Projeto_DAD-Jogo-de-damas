<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Setting;
use App\Services\Checkers\GameEngine;
use App\Services\GameFinisher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\WebSocketService;

class GameController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user('sanctum')?->id;
        $games = Game::with([
            'player1:id,name,rank_points',
            'player2:id,name,rank_points',
        ])
            ->whereIn('status', ['Pending', 'Playing'])
            ->where(function ($query) use ($userId) {
                $query->where('is_bot', false)
                    ->orWhere(function ($q) use ($userId) {
                        $q->where('is_bot', true)
                            ->where('player1_user_id', $userId);
                    });
            })
            ->orderBy('id', 'desc')
            ->get();

        return response()->json($games, 200);
    }

    public function store(Request $request)
    {
        $request->validate(['game_type' => 'in:casual,ranked']);

        $user = $request->user();
        $isBot = $request->boolean('is_bot');
        $gameType = $request->input('game_type', 'casual');
        $stake = 0;

        // guests não podem ranked
        if ($gameType === 'ranked' && $user->is_guest) {
            return response()->json(['error' => 'Convidados não podem jogar partidas competitivas.'], 403);
        }

        $timeLimit = (int) (Setting::where('key', 'game_time_limit')->value('value') ?: 600);

        if ($gameType === 'ranked') {
            if ($isBot) {
                return response()->json(['error' => 'Jogos contra o bot não podem ser rankeados.'], 422);
            }
            $stake = (int) Setting::get('ranked_entry_fee', 5);
            if ($user->coins_balance < $stake) {
                return response()->json(['error' => 'Saldo insuficiente para a entrada do jogo.'], 400);
            }
        }

        $initialBoard = $this->getInitialBoard();

        $game = DB::transaction(function () use ($user, $isBot, $gameType, $stake, $timeLimit, $initialBoard) {
            $game = Game::create([
                'type' => '3',
                'player1_user_id' => $user->id,
                'player2_user_id' => null,
                'is_draw' => false,
                'match_id' => null,
                'game_type' => $gameType,
                'status' => $isBot ? 'Playing' : 'Pending',
                'is_bot' => $isBot,
                'board_state' => $initialBoard,
                'current_turn' => 1,
                'time_left_p1' => $timeLimit,
                'time_left_p2' => $timeLimit,
                'began_at' => now(),
                'last_move_at' => null,
                'moves' => [],
                'position_hashes' => [$this->positionHash($initialBoard, 1)],
                'total_time' => 0,
                'player1_points' => 0,
                'player2_points' => 0,
                'stake' => $stake,
            ]);

            if ($gameType === 'ranked') {
                GameFinisher::charge($user, $game, $stake);
            }

            return $game;
        });

        if (!$isBot) {
            WebSocketService::broadcast([
                'gameId' => $game->id,
                'event' => 'game_created',
            ]);
        }

        return response()->json([
            'message' => 'Jogo criado com sucesso',
            'game' => $game
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $game = Game::with([
            'player1:id,name,rank_points',
            'player2:id,name,rank_points',
        ])->findOrFail($id);

        if ($game->is_bot && (int) $game->player1_user_id !== (int) $request->user('sanctum')?->id) {
            return response()->json([
                'error' => 'Não tens permissão para ver este jogo de treino.'
            ], 403);
        }

        $data = $game->toArray();
        $data['elapsed_seconds'] = ($game->status === 'Playing' && $game->last_move_at)
            ? abs((int) now()->diffInSeconds($game->last_move_at))
            : 0;

        return response()->json($data, 200);
    }

    public function join(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user('sanctum');

        if ($game->is_bot) {
            return response()->json(['error' => 'Não podes entrar num jogo de treino contra bot.'], 403);
        }

        // guests não podem ranked
        if ($game->game_type === 'ranked' && $user->is_guest) {
            return response()->json(['error' => 'Convidados não podem jogar partidas competitivas.'], 403);
        }

        if ($game->status !== 'Pending' || $game->player2_user_id !== null) {
            return response()->json(['error' => 'Este jogo já está cheio.'], 400);
        }

        if ($game->player1()->where('blocked', true)->exists()) {
            return response()->json(['error' => 'O criador deste jogo foi banido.'], 403);
        }

        if ($game->player1_user_id === $user->id) {
            return response()->json(['error' => 'Não podes jogar contra ti próprio.'], 400);
        }

        if ($game->game_type === 'ranked' && $user->coins_balance < $game->stake) {
            return response()->json(['error' => 'Saldo insuficiente para a entrada do jogo.'], 400);
        }

        DB::transaction(function () use ($game, $user) {
            if ($game->game_type === 'ranked') {
                GameFinisher::charge($user, $game, (int) $game->stake);
            }
            $game->player2_user_id = $user->id;
            $game->status = 'Playing';
            $game->began_at = now();
            // last_move_at fica null — timer arranca no 1º movimento
            $game->save();
        });

        WebSocketService::broadcast([
            'gameId' => $game->id,
            'status' => $game->status,
            'player2_user_id' => $game->player2_user_id,
            'board_state' => $game->board_state,
            'current_turn' => $game->current_turn,
            'time_left_p1' => $game->time_left_p1,
            'time_left_p2' => $game->time_left_p2,
            'last_move_at' => $game->last_move_at?->toIso8601String(),
            'event' => 'game_started',
            'player2_name' => $user->name,
        ]);


        return response()->json(['message' => 'Entraste no jogo', 'game' => $game], 200);
    }

    public function cancel(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->player1_user_id !== $user->id) {
            return response()->json(['error' => 'Só o criador pode cancelar o jogo.'], 403);
        }

        if ($game->status !== 'Pending') {
            return response()->json(['error' => 'Só podes cancelar jogos à espera de adversário.'], 400);
        }

        DB::transaction(function () use ($game, $user) {
            if ($game->game_type === 'ranked' && $game->stake > 0) {
                GameFinisher::credit($user, $game, (int) $game->stake);
            }
            $game->status = 'Interrupted';
            $game->ended_at = now();
            $game->save();
        });

        WebSocketService::broadcast([
            'gameId' => $game->id,
            'event' => 'game_cancelled',
        ]);

        return response()->json(['message' => 'Jogo cancelado.'], 200);
    }

    public function move(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->status === 'Ended' || $game->status === 'finished' || $game->status === 'Interrupted') {
            return response()->json(['error' => 'Este jogo já terminou.'], 403);
        }

        if ($game->status !== 'Playing' || (!$game->is_bot && $game->player2_user_id === null)) {
            return response()->json(['error' => 'A aguardar que outro jogador entre na partida.'], 400);
        }

        if ((int) $game->current_turn === 1 && (int) $user->id !== (int) $game->player1_user_id) {
            return response()->json(['error' => 'Não é o teu turno.'], 403);
        }
        if ((int) $game->current_turn === -1 && ($game->is_bot || (int) $user->id !== (int) $game->player2_user_id)) {
            return response()->json(['error' => 'Não é o teu turno.'], 403);
        }

        $now = now();
        $lastMoveAt = $game->last_move_at;

        if ($lastMoveAt) {
            $elapsed = abs((int) $now->diffInSeconds($lastMoveAt));
            if ((int) $game->current_turn === 1) {
                $game->time_left_p1 = max(0, (int) $game->time_left_p1 - $elapsed);
                if ($game->time_left_p1 <= 0) {
                    $game->save();
                    return $this->declareTimeoutWinner($game, $game->player2_user_id);
                }
            } else {
                $game->time_left_p2 = max(0, (int) $game->time_left_p2 - $elapsed);
                if ($game->time_left_p2 <= 0) {
                    $game->save();
                    return $this->declareTimeoutWinner($game, $game->player1_user_id);
                }
            }
        }

        $game->last_move_at = $now;

        $request->validate([
            'from_row' => 'required|integer|min:0|max:7',
            'from_col' => 'required|integer|min:0|max:7',
            'to_row' => 'required|integer|min:0|max:7',
            'to_col' => 'required|integer|min:0|max:7',
        ]);

        $move = $request->only(['from_row', 'from_col', 'to_row', 'to_col']);

        $engine = new GameEngine();
        $player = $game->current_turn;
        $currentBoard = $game->board_state;
        $newBoard = $engine->validateMove($game->board_state, $move, $player);

        if ($newBoard === null) {
            return response()->json(['error' => 'Movimento inválido.'], 422);
        }

        $rowDiff = abs($move['to_row'] - $move['from_row']);
        $isCapture = $rowDiff >= 2;
        $pieceMoved = $currentBoard[$move['from_row']][$move['from_col']];
        $isPawnMove = abs($pieceMoved) === 1;

        if ($isCapture || $isPawnMove) {
            $game->moves_without_capture = 0;
            $game->moves_without_pawn = 0;
        } else {
            $game->moves_without_capture++;
            $game->moves_without_pawn++;
        }

        // Aplicar movimento humano
        $game->board_state = $newBoard;
        $game->current_turn = $player * -1;
        $game->moves = array_merge($game->moves ?? [], [$move]);
        $game->save();

        // Estado APÓS movimento humano (para animação no frontend)
        $boardAfterHuman = $game->board_state;

        // Verificar se humano venceu (oponente sem peças/movimentos)
        $nextPlayer = $game->current_turn;
        $opponentPieces = 0;
        $hasValidMoves = false;
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $piece = $game->board_state[$r][$c];
                if (($nextPlayer === 1 && $piece > 0) || ($nextPlayer === -1 && $piece < 0)) {
                    $opponentPieces++;
                    if (!$hasValidMoves && count($engine->getAllLegalMoves($game->board_state, $nextPlayer)) > 0) {
                        $hasValidMoves = true;
                    }
                }
            }
        }
        $humanWon = ($opponentPieces === 0 || !$hasValidMoves);

        $botMove = null;
        $isGameOver = false;
        $winnerId = null;

        if ($humanWon) {
            $winnerId = ($player === 1) ? $game->player1_user_id : $game->player2_user_id;
            $reason = ($opponentPieces === 0) ? 'no_pieces' : 'blocked';
            $game = GameFinisher::finish($game, $winnerId, $reason);
            $isGameOver = true;
        } else {
            $drawReason = $this->checkDrawRules($game, $engine);

            if ($drawReason !== null) {
                $game = GameFinisher::finish($game, null, $drawReason, true);
                $isGameOver = true;
                $winnerId = null;
            } elseif ($game->is_bot && $game->current_turn === -1) {
                // Bot joga
                $botMoves = $engine->getAllLegalMoves($game->board_state, -1);
                if (count($botMoves) > 0) {
                    usort($botMoves, fn($a, $b) => count($b['captures']) - count($a['captures']));
                    $chosen = $botMoves[0];

                    $path = [];
                    foreach ($chosen['captures'] as $cap) {
                        $path[] = [
                            'row' => $cap['landing_row'],
                            'col' => $cap['landing_col'],
                            'captured_row' => $cap['row'],
                            'captured_col' => $cap['col'],
                        ];
                    }

                    $botMove = [
                        'from_row' => $chosen['from_row'],
                        'from_col' => $chosen['from_col'],
                        'to_row' => $chosen['to_row'],
                        'to_col' => $chosen['to_col'],
                        'path' => $path,
                    ];

                    $botBoard = $engine->validateMove($game->board_state, [
                        'from_row' => $chosen['from_row'],
                        'from_col' => $chosen['from_col'],
                        'to_row' => $chosen['to_row'],
                        'to_col' => $chosen['to_col'],
                    ], -1);

                    if ($botBoard !== null) {
                        $botRowDiff = abs($chosen['to_row'] - $chosen['from_row']);
                        $botCapture = $botRowDiff >= 2;
                        $botPawnMove = abs($game->board_state[$chosen['from_row']][$chosen['from_col']]) === 1;
                        if ($botCapture || $botPawnMove) {
                            $game->moves_without_capture = 0;
                            $game->moves_without_pawn = 0;
                        } else {
                            $game->moves_without_capture++;
                            $game->moves_without_pawn++;
                        }

                        $game->board_state = $botBoard;
                        $game->current_turn = 1;
                        $game->moves = array_merge($game->moves ?? [], [
                            [
                                'from_row' => $chosen['from_row'],
                                'from_col' => $chosen['from_col'],
                                'to_row' => $chosen['to_row'],
                                'to_col' => $chosen['to_col'],
                                'by' => 'bot',
                            ]
                        ]);
                        $game->save();

                        // Verificar se bot venceu
                        $humanPieces = 0;
                        $humanHasMoves = false;
                        for ($r = 0; $r < 8; $r++) {
                            for ($c = 0; $c < 8; $c++) {
                                if ($game->board_state[$r][$c] > 0) {
                                    $humanPieces++;
                                    if (!$humanHasMoves && count($engine->getAllLegalMoves($game->board_state, 1)) > 0) {
                                        $humanHasMoves = true;
                                    }
                                }
                            }
                        }

                        if ($humanPieces === 0 || !$humanHasMoves) {
                            $reason = ($humanPieces === 0) ? 'no_pieces' : 'blocked';
                            $game = GameFinisher::finish($game, null, $reason);
                            $game->loser_user_id = $game->player1_user_id;
                            $game->save();
                            $isGameOver = true;
                            $winnerId = null;
                        } else {
                            $botDrawReason = $this->checkDrawRules($game, $engine);
                            if ($botDrawReason !== null) {
                                $game = GameFinisher::finish($game, null, $botDrawReason, true);
                                $isGameOver = true;
                                $winnerId = null;
                            }
                        }
                    }
                } else {
                    $winnerId = $game->player1_user_id;
                    $game = GameFinisher::finish($game, $winnerId, 'blocked');
                    $isGameOver = true;
                }
            }
        }

        $isDraw = $isGameOver
            && $winnerId === null
            && (str_starts_with($game->end_reason ?? '', 'draw_') || ($game->end_reason ?? '') === 'agreement');

        // Broadcast
        $wsPayload = [
            'gameId' => $game->id,
            'board_state' => $game->board_state,
            'current_turn' => $game->current_turn,
        ];
        if ($isGameOver) {
            $wsPayload['event'] = 'game_over';
            $wsPayload['winner_id'] = $winnerId;
            $wsPayload['end_reason'] = $game->end_reason;
            $wsPayload['is_draw'] = $isDraw;
        } else {
            $wsPayload['event'] = 'move_made';
            $wsPayload['time_left_p1'] = $game->time_left_p1;
            $wsPayload['time_left_p2'] = $game->time_left_p2;
            $wsPayload['last_move_at'] = $game->last_move_at?->toIso8601String();
            $wsPayload['elapsed_seconds'] = 0;
        }
        WebSocketService::broadcast($wsPayload);

        return response()->json([
            'message' => 'Movimento efetuado com sucesso.',
            'board_state' => $game->board_state,
            'board_after_human' => $boardAfterHuman,
            'bot_move' => $botMove,
            'current_turn' => $game->current_turn,
            'is_game_over' => $isGameOver,
            'winner_id' => $winnerId,
            'time_left_p1' => $game->time_left_p1,
            'time_left_p2' => $game->time_left_p2,
            'last_move_at' => $game->last_move_at?->toIso8601String(),
            'elapsed_seconds' => 0,
            'end_reason' => $game->end_reason,
            'is_draw' => $isDraw,
        ], 200);
    }


    private function checkDrawRules(Game $game, GameEngine $engine): ?string
    {
        // lei dos 20 lances (20 por cada cor = 40 totais)
        if ($game->moves_without_capture >= 40) {
            return 'draw_20_moves';
        }

        // 12 lances — 3 damas vs 1 dama, sem peões, dama no rio
        $whiteKings = 0;
        $blackKings = 0;
        $whitePawns = 0;
        $blackPawns = 0;
        $whiteKingInRio = false;
        $blackKingInRio = false;

        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $p = $game->board_state[$r][$c];
                if ($p === 1)
                    $whitePawns++;
                if ($p === -1)
                    $blackPawns++;
                if ($p === 2) {
                    $whiteKings++;
                    if ($r + $c === 7)
                        $whiteKingInRio = true;
                }
                if ($p === -2) {
                    $blackKings++;
                    if ($r + $c === 7)
                        $blackKingInRio = true;
                }
            }
        }

        $isForcadaConfig = ($whitePawns === 0 && $blackPawns === 0)
            && (
                ($whiteKings === 3 && $blackKings === 1 && $whiteKingInRio)
                || ($blackKings === 3 && $whiteKings === 1 && $blackKingInRio)
            );

        if ($isForcadaConfig) {
            if (!$game->forcada_active) {
                $game->forcada_active = true;
                $game->forcada_count = 0;
                $game->save();
            } else {
                $game->forcada_count++;
                $game->save();
                if ($game->forcada_count >= 12) {
                    return 'draw_forcada';
                }
            }
        } else {
            if ($game->forcada_active) {
                $game->forcada_active = false;
                $game->forcada_count = 0;
                $game->save();
            }
        }

        // repetição de posições (3 vezes a mesma posição com o mesmo jogador a jogar)
        $hash = $this->positionHash($game->board_state, $game->current_turn);
        $hashes = $game->position_hashes ?? [];
        $hashes[] = $hash;
        $game->position_hashes = $hashes;
        $game->save();

        $count = array_count_values($hashes)[$hash] ?? 0;
        if ($count >= 3) {
            return 'draw_repetition';
        }

        return null;
    }

    private function positionHash(array $board, int $turn): string
    {
        return md5(json_encode($board) . '|' . $turn);
    }

    public function resign(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->status !== 'Playing') {
            return response()->json(['error' => 'Só podes desistir de um jogo em curso.'], 400);
        }

        if ($user->id !== $game->player1_user_id && $user->id !== $game->player2_user_id) {
            return response()->json(['error' => 'Não fazes parte deste jogo.'], 403);
        }

        $winnerId = ($game->player1_user_id === $user->id) ? $game->player2_user_id : $game->player1_user_id;
        $game = GameFinisher::finish($game, $winnerId, 'resignation');

        WebSocketService::broadcast([
            'gameId' => $game->id,
            'board_state' => $game->board_state,
            'current_turn' => $game->current_turn,
            'event' => 'game_over',
            'winner_id' => $game->winner_user_id,
            'end_reason' => 'resignation',
        ]);

        return response()->json(['message' => 'Desististe do jogo.']);
    }

    public function validMoves(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->status !== 'Playing' || (!$game->is_bot && $game->player2_user_id === null)) {
            return response()->json([], 200);
        }

        $player = (int) $game->current_turn;

        if (
            !$user
            || ($player === 1 && (int) $user->id !== (int) $game->player1_user_id)
            || ($player === -1 && ($game->is_bot || (int) $user->id !== (int) $game->player2_user_id))
        ) {
            return response()->json([], 200);
        }

        $fromRow = $request->input('from_row');
        $fromCol = $request->input('from_col');

        $engine = new GameEngine();
        $allLegalMoves = $engine->getAllLegalMoves($game->board_state, $player);

        $validMoves = [];
        foreach ($allLegalMoves as $move) {
            if ($move['from_row'] == $fromRow && $move['from_col'] == $fromCol) {
                $path = [];
                foreach ($move['captures'] as $cap) {
                    $path[] = [
                        'row' => $cap['landing_row'],
                        'col' => $cap['landing_col'],
                        'captured_row' => $cap['row'],
                        'captured_col' => $cap['col']
                    ];
                }
                $validMoves[] = [
                    'to_row' => $move['to_row'],
                    'to_col' => $move['to_col'],
                    'path' => $path
                ];
            }
        }
        return response()->json($validMoves);
    }

    private function getInitialBoard()
    {
        return [
            [0, -1, 0, -1, 0, -1, 0, -1],
            [-1, 0, -1, 0, -1, 0, -1, 0],
            [0, -1, 0, -1, 0, -1, 0, -1],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [1, 0, 1, 0, 1, 0, 1, 0],
            [0, 1, 0, 1, 0, 1, 0, 1],
            [1, 0, 1, 0, 1, 0, 1, 0]
        ];
    }

    public function offerDraw(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->status !== 'Playing') {
            return response()->json(['error' => 'O jogo não está em curso.'], 400);
        }

        if ($user->id !== $game->player1_user_id && $user->id !== $game->player2_user_id) {
            return response()->json(['error' => 'Não fazes parte deste jogo.'], 403);
        }

        if ($game->draw_offered_by !== null) {
            return response()->json(['error' => 'Já existe uma proposta de empate pendente.'], 400);
        }

        if ($game->game_type === 'tournament') {
            return response()->json(['error' => 'Em jogos de torneio não é possível propor empate.'], 400);
        }

        $game->draw_offered_by = $user->id;
        $game->save();

        WebSocketService::broadcast([
            'gameId' => $game->id,
            'event' => 'draw_offered',
            'draw_offered_by' => $user->id,
            'draw_offered_by_name' => $user->name,
        ]);

        return response()->json(['message' => 'Proposta de empate enviada com sucesso.']);
    }

    public function respondDraw(Request $request, $id)
    {
        $request->validate(['accept' => 'required|boolean']);

        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->status !== 'Playing') {
            return response()->json(['error' => 'O jogo não está em curso.'], 400);
        }

        if ($user->id !== $game->player1_user_id && $user->id !== $game->player2_user_id) {
            return response()->json(['error' => 'Não fazes parte deste jogo.'], 403);
        }

        if ($game->draw_offered_by === null) {
            return response()->json(['error' => 'Não existe nenhuma proposta de empate.'], 400);
        }

        if ((int) $game->draw_offered_by === (int) $user->id) {
            return response()->json(['error' => 'Não podes responder à tua própria proposta de empate.'], 403);
        }

        if ($request->boolean('accept')) {
            $game = GameFinisher::finish($game, null, 'agreement', true);

            WebSocketService::broadcast([
                'gameId' => $game->id,
                'event' => 'game_over',
                'winner_id' => null,
                'is_draw' => true,
                'end_reason' => 'agreement',
            ]);

            return response()->json(['message' => 'Empate aceite. O jogo terminou empatado.']);
        }

        $game->draw_offered_by = null;
        $game->save();

        WebSocketService::broadcast([
            'gameId' => $game->id,
            'event' => 'draw_declined',
        ]);

        return response()->json(['message' => 'Proposta de empate recusada.']);
    }

    private function declareTimeoutWinner($game, $winnerId)
    {
        $game = GameFinisher::finish($game, $winnerId, 'timeout');

        if ($game->wasChanged('status')) {
            WebSocketService::broadcast([
                'gameId' => $game->id,
                'board_state' => $game->board_state,
                'current_turn' => $game->current_turn,
                'event' => 'game_over',
                'winner_id' => $game->winner_user_id,
                'end_reason' => 'timeout',
            ]);
        }

        return response()->json([
            'message' => 'Tempo esgotado.',
            'winner_id' => $game->winner_user_id,
        ], 200);
    }

    public function checkTimeout(Request $request, $id)
    {
        $game = Game::findOrFail($id);

        if ($game->status !== 'Playing' || (!$game->is_bot && $game->player2_user_id === null)) {
            return response()->json(['status' => $game->status]);
        }

        $now = now();
        $lastMoveAt = $game->last_move_at;

        if (!$lastMoveAt) {
            return response()->json(['status' => 'Playing']);
        }

        $elapsed = abs((int) $now->diffInSeconds($lastMoveAt));
        $currentPlayerTime = (int) ((int) $game->current_turn === 1 ? $game->time_left_p1 : $game->time_left_p2);

        if ($elapsed >= $currentPlayerTime) {
            if ((int) $game->current_turn === 1) {
                $game->time_left_p1 = 0;
                $winnerId = $game->player2_user_id;
            } else {
                $game->time_left_p2 = 0;
                $winnerId = $game->player1_user_id;
            }
            $game->save();

            $this->declareTimeoutWinner($game, $winnerId);

            return response()->json([
                'status' => 'Ended',
                'end_reason' => 'timeout',
                'winner_id' => $winnerId,
            ]);
        }

        return response()->json([
            'status' => 'Playing',
            'elapsed' => $elapsed,
            'time_left' => $currentPlayerTime - $elapsed,
            'last_move_at' => $lastMoveAt->toIso8601String(),
        ]);
    }
}