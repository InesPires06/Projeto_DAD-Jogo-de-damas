<?php

namespace App\Services;

use App\Models\CoinTransaction;
use App\Models\CoinTransactionType;
use App\Models\Game;
use App\Models\Setting;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TournamentService
{
    public static function entryTransactionTypeId(): int
    {
        $id = CoinTransactionType::where('name', 'Tournament entry')
            ->where('type', 'D')
            ->value('id')
            ?? CoinTransactionType::where('name', 'Tournament fee')
                ->where('type', 'D')
                ->value('id');

        if (!$id) {
            throw new \RuntimeException('Tipo de transação de inscrição de torneio não encontrado.');
        }

        return (int) $id;
    }

    public static function creditTransactionTypeId(): int
    {
        $id = CoinTransactionType::where('name', 'Tournament prize')
            ->where('type', 'C')
            ->value('id');

        if (!$id) {
            throw new \RuntimeException('Tipo de transação "Tournament prize" não encontrado.');
        }

        return (int) $id;
    }

    public static function refundUser(User $user, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $lockedUser = User::lockForUpdate()->findOrFail($user->id);
        $lockedUser->increment('coins_balance', $amount);

        CoinTransaction::create([
            'user_id' => $lockedUser->id,
            'coin_transaction_type_id' => self::creditTransactionTypeId(),
            'coins' => $amount,
            'transaction_datetime' => now(),
        ]);
    }

    public static function start(Tournament $tournament): Tournament
    {
        $tournament = Tournament::lockForUpdate()->findOrFail($tournament->id);

        if ($tournament->status !== 'open') {
            return $tournament;
        }

        $playerIds = $tournament->players()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        if (count($playerIds) !== (int) $tournament->max_players) {
            throw new \DomainException('O torneio ainda não está completo.');
        }

        shuffle($playerIds);

        $matches = [];
        $createdGameIds = [];

        for ($i = 0; $i < count($playerIds); $i += 2) {
            $p1Id = $playerIds[$i];
            $p2Id = $playerIds[$i + 1];
            $game = self::createTournamentGame($tournament, $p1Id, $p2Id, 1);

            $createdGameIds[] = (int) $game->id;
            $matches[] = [
                'slot' => intdiv($i, 2),
                'player1_id' => $p1Id,
                'player2_id' => $p2Id,
                'game_ids' => [(int) $game->id],
                'current_game_id' => (int) $game->id,
                'winner_id' => null,
                'status' => 'playing',
            ];
        }

        $totalRounds = (int) log((int) $tournament->max_players, 2);

        $tournament->update([
            'status' => 'in_progress',
            'started_at' => now(),
            'bracket' => [
                'total_rounds' => $totalRounds,
                'rounds' => [
                    [
                        'number' => 1,
                        'matches' => $matches,
                    ],
                ],
            ],
        ]);

        $tournamentId = $tournament->id;

        DB::afterCommit(function () use ($createdGameIds, $tournamentId) {
            foreach ($createdGameIds as $gameId) {
                WebSocketService::broadcast([
                    'gameId' => $gameId,
                    'event' => 'game_created',
                ]);
            }

            WebSocketService::broadcast([
                'tournamentId' => $tournamentId,
                'event' => 'tournament_started',
            ]);
        });

        return $tournament->fresh();
    }

    public static function onGameFinished(Game $game): void
    {
        if (!$game->tournament_id) {
            return;
        }

        $tournament = Tournament::lockForUpdate()->find($game->tournament_id);

        if (!$tournament || $tournament->status !== 'in_progress') {
            return;
        }

        $bracket = $tournament->bracket;

        if (!is_array($bracket) || empty($bracket['rounds'])) {
            return;
        }

        $foundRoundIdx = null;
        $foundMatchIdx = null;

        foreach ($bracket['rounds'] as $rIdx => $round) {
            foreach ($round['matches'] ?? [] as $mIdx => $match) {
                if (
                    (int) ($match['current_game_id'] ?? 0) === (int) $game->id
                    && ($match['status'] ?? '') !== 'ended'
                ) {
                    $foundRoundIdx = $rIdx;
                    $foundMatchIdx = $mIdx;
                    break 2;
                }
            }
        }

        if ($foundRoundIdx === null || $foundMatchIdx === null) {
            return;
        }

        $tournamentId = $tournament->id;
        $roundNumber = (int) $bracket['rounds'][$foundRoundIdx]['number'];
        $match = $bracket['rounds'][$foundRoundIdx]['matches'][$foundMatchIdx];

        // Empate: cria automaticamente jogo de desempate com cores trocadas
        if ($game->is_draw || $game->winner_user_id === null) {
            $rematch = self::createTournamentGame(
                $tournament,
                (int) $game->player2_user_id,
                (int) $game->player1_user_id,
                $roundNumber
            );

            $match['game_ids'][] = (int) $rematch->id;
            $match['current_game_id'] = (int) $rematch->id;
            $bracket['rounds'][$foundRoundIdx]['matches'][$foundMatchIdx] = $match;

            $tournament->bracket = $bracket;
            $tournament->save();

            $rematchId = (int) $rematch->id;

            DB::afterCommit(function () use ($rematchId, $tournamentId) {
                WebSocketService::broadcast([
                    'gameId' => $rematchId,
                    'event' => 'game_created',
                ]);

                WebSocketService::broadcast([
                    'tournamentId' => $tournamentId,
                    'event' => 'tournament_updated',
                ]);
            });

            return;
        }

        // Vitória definida
        $winnerId = (int) $game->winner_user_id;
        $loserId = ($winnerId === (int) $game->player1_user_id)
            ? (int) $game->player2_user_id
            : (int) $game->player1_user_id;

        $match['winner_id'] = $winnerId;
        $match['status'] = 'ended';
        $bracket['rounds'][$foundRoundIdx]['matches'][$foundMatchIdx] = $match;

        $totalRounds = (int) ($bracket['total_rounds'] ?? log(max(2, (int) $tournament->max_players), 2));
        $loserPosition = (1 << max(0, $totalRounds - $roundNumber)) + 1;

        $tournament->players()->updateExistingPivot($loserId, [
            'position' => $loserPosition,
        ]);

        $currentMatches = $bracket['rounds'][$foundRoundIdx]['matches'];
        $allFinished = collect($currentMatches)->every(fn ($m) => !empty($m['winner_id']));

        // Ainda há jogos em curso nesta ronda
        if (!$allFinished) {
            $tournament->bracket = $bracket;
            $tournament->save();

            DB::afterCommit(function () use ($tournamentId) {
                WebSocketService::broadcast([
                    'tournamentId' => $tournamentId,
                    'event' => 'tournament_updated',
                ]);
            });

            return;
        }

        usort($currentMatches, fn ($a, $b) => ($a['slot'] ?? 0) <=> ($b['slot'] ?? 0));

        // Final terminada
        if (count($currentMatches) === 1) {
            $tournament->players()->updateExistingPivot($winnerId, [
                'position' => 1,
            ]);

            $tournament->bracket = $bracket;
            $tournament->status = 'ended';
            $tournament->winner_id = $winnerId;
            $tournament->ended_at = now();
            $tournament->save();

            $prize = (int) $tournament->prize_pool;
            if ($prize > 0) {
                self::refundUser(User::findOrFail($winnerId), $prize);
            }

            DB::afterCommit(function () use ($tournamentId) {
                WebSocketService::broadcast([
                    'tournamentId' => $tournamentId,
                    'event' => 'tournament_ended',
                ]);
            });

            return;
        }

        // Gerar ronda seguinte
        $nextRoundNumber = $roundNumber + 1;
        $nextMatches = [];
        $createdGameIds = [];

        for ($i = 0; $i < count($currentMatches); $i += 2) {
            if (!isset($currentMatches[$i + 1])) {
                break;
            }

            $p1Id = (int) $currentMatches[$i]['winner_id'];
            $p2Id = (int) $currentMatches[$i + 1]['winner_id'];
            $nextGame = self::createTournamentGame($tournament, $p1Id, $p2Id, $nextRoundNumber);

            $createdGameIds[] = (int) $nextGame->id;
            $nextMatches[] = [
                'slot' => intdiv($i, 2),
                'player1_id' => $p1Id,
                'player2_id' => $p2Id,
                'game_ids' => [(int) $nextGame->id],
                'current_game_id' => (int) $nextGame->id,
                'winner_id' => null,
                'status' => 'playing',
            ];
        }

        $bracket['rounds'][] = [
            'number' => $nextRoundNumber,
            'matches' => $nextMatches,
        ];

        $tournament->bracket = $bracket;
        $tournament->save();

        DB::afterCommit(function () use ($createdGameIds, $tournamentId) {
            foreach ($createdGameIds as $gameId) {
                WebSocketService::broadcast([
                    'gameId' => $gameId,
                    'event' => 'game_created',
                ]);
            }

            WebSocketService::broadcast([
                'tournamentId' => $tournamentId,
                'event' => 'tournament_updated',
            ]);
        });
    }

    private static function createTournamentGame(
        Tournament $tournament,
        int $player1Id,
        int $player2Id,
        int $round
    ): Game {
        $timeLimit = (int) (Setting::where('key', 'game_time_limit')->value('value') ?: 600);
        $initialBoard = self::initialBoard();

        return Game::create([
            'type' => '3',
            'player1_user_id' => $player1Id,
            'player2_user_id' => $player2Id,
            'is_draw' => false,
            'match_id' => null,
            'game_type' => 'tournament',
            'tournament_id' => $tournament->id,
            'round' => $round,
            'status' => 'Playing',
            'is_bot' => false,
            'board_state' => $initialBoard,
            'current_turn' => 1,
            'time_left_p1' => $timeLimit,
            'time_left_p2' => $timeLimit,
            'began_at' => now(),
            'last_move_at' => null,
            'moves' => [],
            'position_hashes' => [md5(json_encode($initialBoard) . '|1')],
            'total_time' => 0,
            'player1_points' => 0,
            'player2_points' => 0,
            'stake' => 0,
        ]);
    }

    private static function initialBoard(): array
    {
        return [
            [0, -1, 0, -1, 0, -1, 0, -1],
            [-1, 0, -1, 0, -1, 0, -1, 0],
            [0, -1, 0, -1, 0, -1, 0, -1],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [1, 0, 1, 0, 1, 0, 1, 0],
            [0, 1, 0, 1, 0, 1, 0, 1],
            [1, 0, 1, 0, 1, 0, 1, 0],
        ];
    }
}