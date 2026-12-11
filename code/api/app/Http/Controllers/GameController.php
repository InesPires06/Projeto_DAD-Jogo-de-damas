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

        $game->player2_user_id = $user->id;
        $game->status = 'Playing'; // <-- Mudou aqui
        $game->save();

        try {
            Http::post('http://localhost:3000/broadcast-move', [
                'gameId' => $game->id,
                'boardState' => $game->board_state,
                'currentTurn' => $game->current_turn,
                'event' => 'game_started'
            ]);
        } catch (\Exception $e) {}

        return response()->json(['message' => 'Entraste no jogo', 'game' => $game], 200);
    }

    /**
     * 5. Fazer um Movimento
     */
    public function move(Request $request, $id)
    {
        $game = Game::findOrFail($id);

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

        $newBoard = $engine->validateMove($currentBoard, $move, $player);

        if ($newBoard === null) {
            return response()->json([
                'error' => 'Movimento inválido ou ilegal segundo as regras das Damas.'
            ], 422);
        }

        $game->board_state = $newBoard;
        $game->current_turn = $player * -1;

        $moves = $game->moves ?? [];
        $moves[] = $move;
        $game->moves = $moves;
        $game->save();

        // AVISAR O NODE.JS (WebSocket) DO MOVIMENTO
        try {
            Http::post('http://localhost:3000/broadcast-move', [
                'gameId' => $game->id,
                'boardState' => $game->board_state,
                'currentTurn' => $game->current_turn,
                'event' => 'move_made'
            ]);
        } catch (\Exception $e) {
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
        // Lógica simples de desistência (o adversário ganha)
        $game->status = 'finished';
        $game->end_reason = 'resignation';
        $game->winner_user_id = ($game->player1_user_id === $request->user()->id) ? $game->player2_user_id : $game->player1_user_id;
        $game->save();

        return response()->json(['message' => 'Desististe do jogo.']);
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