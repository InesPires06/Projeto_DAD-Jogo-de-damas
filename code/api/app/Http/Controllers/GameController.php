<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Game;
use App\Services\Checkers\GameEngine;

class GameController extends Controller
{
    public function move(Request $request, $id)
    {
        // 1. Procurar o jogo
        $game = Game::findOrFail($id);

        // 2. Validar os dados recebidos (from_row, from_col, to_row, to_col)
        $request->validate([
            'from_row' => 'required|integer|min:0|max:7',
            'from_col' => 'required|integer|min:0|max:7',
            'to_row'   => 'required|integer|min:0|max:7',
            'to_col'   => 'required|integer|min:0|max:7',
        ]);

        $move = $request->only(['from_row', 'from_col', 'to_row', 'to_col']);

        // 3. Chamar o Motor de Jogo
        $engine = new GameEngine();
        
        // O 'current_turn' do jogo diz-nos de quem é a vez (1 para Brancas, -1 para Pretas)
        $player = $game->current_turn; 
        
        // O board_state vem da BD e é transformado em array pelo Model
        $currentBoard = $game->board_state;

        $newBoard = $engine->validateMove($currentBoard, $move, $player);

        // 4. Verificar se o movimento foi válido
        if ($newBoard === null) {
            return response()->json([
                'error' => 'Movimento inválido ou ilegal segundo as regras das Damas.'
            ], 422); // 422 Unprocessable Entity
        }

        // 5. Se for válido, atualizar o jogo na base de dados
        $game->board_state = $newBoard;
        $game->current_turn = $player * -1; // Troca o turno (1 passa a -1, -1 passa a 1)
        
        // Guardar o histórico do movimento (para o replay)
        $moves = $game->moves ?? [];
        $moves[] = $move;
        $game->moves = $moves;
        
        $game->save();

        // 6. Devolver a resposta de sucesso
        return response()->json([
            'message' => 'Movimento efetuado com sucesso.',
            'board_state' => $newBoard,
            'current_turn' => $game->current_turn
        ], 200);
    }
}