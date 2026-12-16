<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\Request;

class UserGamesController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $base = Game::where('status', 'Ended')
            ->where(function ($q) use ($user) {
                $q->where('player1_user_id', $user->id)
                    ->orWhere('player2_user_id', $user->id);
            });

        $played = (clone $base)->count();
        $draws = (clone $base)->where('is_draw', true)->count();
        $wins = (clone $base)->where('winner_user_id', $user->id)->count();

        $games = (clone $base)
            ->with(['player1:id,name,nickname', 'player2:id,name,nickname'])
            ->orderByDesc('ended_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->through(function ($game) use ($user) {
                $opponent = ($game->player1_user_id === $user->id) ? $game->player2 : $game->player1;

                if ($game->is_draw) {
                    $result = 'draw';
                } elseif ($game->winner_user_id === $user->id) {
                    $result = 'win';
                } else {
                    $result = 'loss';
                }

                return [
                    'id' => $game->id,
                    'opponent' => $opponent?->nickname ?? $opponent?->name ?? 'Bot',
                    'result' => $result,
                    'game_type' => $game->game_type,
                    'is_bot' => (bool) $game->is_bot,
                    'stake' => (int) $game->stake,
                    'ended_at' => $game->ended_at,
                    'total_time' => $game->total_time,
                ];
            });

        return response()->json([
            'stats' => [
                'played' => $played,
                'wins' => $wins,
                'losses' => $played - $wins - $draws,
                'draws' => $draws,
            ],
            'games' => $games,
        ]);
    }
}