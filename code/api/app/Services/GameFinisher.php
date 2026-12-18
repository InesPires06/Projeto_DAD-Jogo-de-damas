<?php

namespace App\Services;

use App\Models\CoinTransaction;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GameFinisher
{
    private const TYPE_GAME_FEE = 3;
    private const TYPE_GAME_PAYOUT = 5;
    private const ELO_K = 32;

    public static function charge(User $user, Game $game, int $amount): void
    {
        self::apply($user, $game, -$amount, self::TYPE_GAME_FEE);
    }

    public static function credit(User $user, Game $game, int $amount): void
    {
        self::apply($user, $game, $amount, self::TYPE_GAME_PAYOUT);
    }

    private static function apply(User $user, Game $game, int $coins, int $typeId): void
    {
        $user->coins_balance += $coins;
        $user->save();

        CoinTransaction::create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'coin_transaction_type_id' => $typeId,
            'coins' => $coins,
            'transaction_datetime' => now(),
        ]);
    }

    public static function finish(Game $game, ?int $winnerId, string $reason, bool $draw = false): Game
    {
        return DB::transaction(function () use ($game, $winnerId, $reason, $draw) {
            $game = Game::lockForUpdate()->findOrFail($game->id);

            if ($game->status === 'Ended') {
                return $game;
            }

            $loserId = null;
            if (!$draw && $winnerId !== null) {
                $loserId = ($winnerId === $game->player1_user_id)
                    ? $game->player2_user_id
                    : $game->player1_user_id;
            }

            $game->status = 'Ended';
            $game->end_reason = $reason;
            $game->is_draw = $draw;
            $game->winner_user_id = $draw ? null : $winnerId;
            $game->loser_user_id = $loserId;
            $game->ended_at = now();
            $game->total_time = $game->began_at ? abs($game->began_at->diffInSeconds($game->ended_at)) : 0;
            $game->save();

            if ($game->game_type === 'ranked' && !$game->is_bot && $game->player2_user_id) {
                self::settleRanked($game, $draw);
            }

            if ($game->game_type === 'tournament' && $game->tournament_id) {
                TournamentService::onGameFinished($game);
            }

            return $game;
        });
    }

    private static function settleRanked(Game $game, bool $draw): void
    {
        $stake = (int) $game->stake;
        $p1 = User::findOrFail($game->player1_user_id);
        $p2 = User::findOrFail($game->player2_user_id);

        if ($draw) {
            self::credit($p1, $game, $stake);
            self::credit($p2, $game, $stake);
            $s1 = 0.5;
        } else {
            $winner = ($game->winner_user_id === $p1->id) ? $p1 : $p2;
            self::credit($winner, $game, $stake * 2);
            $s1 = ($winner->id === $p1->id) ? 1 : 0;
        }

        $e1 = 1 / (1 + pow(10, ($p2->rank_points - $p1->rank_points) / 400));
        $p1->rank_points = max(0, (int) round($p1->rank_points + self::ELO_K * ($s1 - $e1)));
        $p2->rank_points = max(0, (int) round($p2->rank_points + self::ELO_K * ((1 - $s1) - (1 - $e1))));
        $p1->save();
        $p2->save();
    }
}