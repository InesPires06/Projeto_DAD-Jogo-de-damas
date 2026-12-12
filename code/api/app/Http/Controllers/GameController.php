<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Game;
use App\Services\Checkers\GameEngine;
use Illuminate\Support\Facades\Http; // Para o WebSocket

class GameController extends Controller
{
    /**
     * 1. Listar Jogos (Para o Lobby)
     */
    public function index()
    {
        $games = Game::with(['player1', 'player2'])
            ->whereIn('status', ['Pending', 'Playing']) // <-- Mudou aqui
            ->orderBy('id', 'desc')
            ->get();

        return response()->json($games, 200);
    }


    /**
     * 2. Criar Jogo (Botão "+ Criar Jogo")
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $isBot = $request->input('is_bot', false);

        $game = Game::create([
            'type' => '3',
            'player1_user_id' => $user->id,
            'player2_user_id' => null,
            'is_draw' => false,
            'match_id' => null,
            'game_type' => $request->input('game_type', 'casual'),
            'status' => $isBot ? 'Playing' : 'Pending', // <-- Mudou aqui
            'is_bot' => $isBot,
            'board_state' => $this->getInitialBoard(),
            'current_turn' => 1,
            'time_left_p1' => 600,
            'time_left_p2' => 600,
            'began_at' => now(),
            'moves' => [],
            'total_time' => 0,
            'player1_points' => 0,
            'player2_points' => 0,
            'stake' => 0,
        ]);

        return response()->json([
            'message' => 'Jogo criado com sucesso',
            'game' => $game
        ], 201);
    }

    /**
     * 3. Ver um Jogo Específico
     */
    public function show($id)
    {
        $game = Game::with(['player1', 'player2'])->findOrFail($id);
        return response()->json($game, 200);
    }

    /**
     * 4. Entrar num Jogo (Botão "Entrar no Jogo")
     */
    public function join(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        if ($game->player2_user_id !== null) {
            return response()->json(['error' => 'Este jogo já está cheio.'], 400);
        }

        if ($game->player1_user_id === $user->id) {
            return response()->json(['error' => 'Não podes jogar contra ti próprio.'], 400);
        }

        $game->player2_user_id = $user->id;
        $game->status = 'Playing';
        $game->save();

        try {
            Http::post('http://localhost:3000/broadcast-move', [
                'gameId' => $game->id,
                'boardState' => $game->board_state,
                'currentTurn' => $game->current_turn,
                'event' => 'game_started',
                'player2_name' => $user->name
            ]);
        } catch (\Exception $e) {
        }

        return response()->json(['message' => 'Entraste no jogo', 'game' => $game], 200);
    }

    /**
     * 5. Fazer um Movimento
     */
    public function move(Request $request, $id)
    {
        $game = Game::findOrFail($id);

        if ($game->status === 'Ended' || $game->status === 'finished') {
            return response()->json(['error' => 'Este jogo já terminou.'], 403);
        }

        $request->validate([
            'from_row' => 'required|integer|min:0|max:7',
            'from_col' => 'required|integer|min:0|max:7',
            'to_row' => 'required|integer|min:0|max:7',
            'to_col' => 'required|integer|min:0|max:7',
        ]);

        $move = $request->only(['from_row', 'from_col', 'to_row', 'to_col']);

        if ($game->status === 'Pending' && !$game->is_bot) {
            return response()->json(['error' => 'O jogo ainda não começou.'], 400);
        }

        $user = $request->user();
        if ($game->current_turn === 1 && $user->id !== $game->player1_user_id) {
            return response()->json(['error' => 'Não é o teu turno.'], 403);
        }
        if ($game->current_turn === -1 && $user->id !== $game->player2_user_id) {
            return response()->json(['error' => 'Não é o teu turno.'], 403);
        }

        $engine = new GameEngine();
        $player = $game->current_turn;
        $currentBoard = $game->board_state;

        $newBoard = $engine->validateMove($currentBoard, $move, $player);

        if ($newBoard === null) {
            return response()->json(['error' => 'Movimento inválido.'], 422);
        }

        $game->board_state = $newBoard;
        $game->current_turn = $player * -1;

        $moves = $game->moves ?? [];
        $moves[] = $move;
        $game->moves = $moves;
        $game->save();

        // VERIFICAR SE O JOGO ACABOU
        $opponentPieces = 0;
        $hasValidMoves = false;
        $nextPlayer = $game->current_turn;

        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $piece = $newBoard[$r][$c];
                if (($nextPlayer === 1 && $piece > 0) || ($nextPlayer === -1 && $piece < 0)) {
                    $opponentPieces++;
                    if (!$hasValidMoves) {
                        // Verifica se tem jogadas
                        $allMoves = $engine->getAllLegalMoves($newBoard, $nextPlayer);
                        if (count($allMoves) > 0) {
                            $hasValidMoves = true;
                        }
                    }
                }
            }
        }

        $isGameOver = ($opponentPieces === 0 || !$hasValidMoves);

        if ($isGameOver) {
            $game->status = 'Ended';
            $game->end_reason = ($opponentPieces === 0) ? 'no_pieces' : 'blocked';
            $game->winner_user_id = ($nextPlayer === 1) ? $game->player2_user_id : $game->player1_user_id;
            $game->ended_at = now();
            $game->save();

            // Envia apenas o evento de Fim de Jogo
            try {
                Http::post('http://localhost:3000/broadcast-move', [
                    'gameId' => $game->id,
                    'boardState' => $game->board_state,
                    'currentTurn' => $game->current_turn,
                    'event' => 'game_over',
                    'winner_id' => $game->winner_user_id,
                    'end_reason' => $game->end_reason
                ]);
            } catch (\Exception $e) {
            }
        } else {
            // Envia apenas o evento de Movimento Normal
            try {
                Http::post('http://localhost:3000/broadcast-move', [
                    'gameId' => $game->id,
                    'boardState' => $game->board_state,
                    'currentTurn' => $game->current_turn,
                    'event' => 'move_made'
                ]);
            } catch (\Exception $e) {
            }
        }

        return response()->json([
            'message' => 'Movimento efetuado com sucesso.',
            'board_state' => $newBoard,
            'current_turn' => $game->current_turn
        ], 200);
    }

    /**
     * 6. Desistir do Jogo
     */
    public function resign(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $user = $request->user();

        // O jogo termina
        $game->status = 'Ended'; // Usa 'Ended' para ficar de acordo com o resto do sistema
        $game->end_reason = 'resignation';

        // Quem desistiu perde, o outro ganha
        $game->winner_user_id = ($game->player1_user_id === $user->id) ? $game->player2_user_id : $game->player1_user_id;
        $game->ended_at = now();
        $game->save();

        // AVISAR O WEBSOCKET QUE O JOGO TERMINOU POR DESISTÊNCIA
        try {
            Http::post('http://localhost:3000/broadcast-move', [
                'gameId' => $game->id,
                'boardState' => $game->board_state,
                'currentTurn' => $game->current_turn,
                'event' => 'game_over', // Evento de fim de jogo
                'winner_id' => $game->winner_user_id,
                'end_reason' => 'resignation' // Envia o motivo
            ]);
        } catch (\Exception $e) {
            \Log::error("Erro no WebSocket (resign): " . $e->getMessage());
        }

        return response()->json(['message' => 'Desististe do jogo.']);
    }

    public function validMoves(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $fromRow = $request->input('from_row');
        $fromCol = $request->input('from_col');
        $player = $game->current_turn;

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

    /**
     * Função Auxiliar: Gera o tabuleiro inicial das Damas
     */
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
}