<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use App\Services\WebSocketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TournamentController extends Controller
{
    // Listar torneios
    public function index()
    {
        return response()->json(
            Tournament::with([
                'creator:id,name',
                'winner:id,name',
            ])
                ->withCount('players')
                ->where('status', '!=', 'cancelled')
                ->orderByDesc('id')
                ->get()
        );
    }

    // Consultar um torneio
    public function show(Tournament $tournament)
    {
        return response()->json($this->formatTournament($tournament));
    }

    // Criar torneio (apenas admin)
    public function store(Request $request)
    {
        if ($request->user()->type !== 'A' || $request->user()->is_guest) {
            return response()->json([
                'message' => 'Não tens permissões para criar torneios.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'entry_fee' => 'required|integer|min:0',
            'max_players' => 'required|integer|in:4,8,16',
        ]);

        $tournament = Tournament::create([
            'name' => $validated['name'],
            'entry_fee' => $validated['entry_fee'],
            'prize_pool' => 0,
            'max_players' => $validated['max_players'],
            'status' => 'open',
            'created_by' => $request->user()->id,
        ]);

        WebSocketService::broadcast([
            'tournamentId' => $tournament->id,
            'event' => 'tournament_created',
        ]);

        return response()->json([
            'message' => 'Torneio criado com sucesso!',
            'tournament' => $this->formatTournament($tournament),
        ], 201);
    }

    // Inscrever jogador num torneio
    public function join(Request $request, Tournament $tournament)
    {
        $user = $request->user();

        if ($user->is_guest) {
            return response()->json([
                'message' => 'Tens de ter uma conta para participar.',
            ], 403);
        }

        if ($user->blocked) {
            return response()->json([
                'message' => 'A tua conta está banida.',
            ], 403);
        }

        return DB::transaction(function () use ($tournament, $user) {
            $tournament = Tournament::whereKey($tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tournament->status !== 'open') {
                return response()->json([
                    'message' => 'Este torneio já não aceita inscrições.',
                ], 400);
            }

            if ($tournament->players()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'message' => 'Já estás inscrito neste torneio.',
                ], 400);
            }

            if ($tournament->players()->count() >= (int) $tournament->max_players) {
                return response()->json([
                    'message' => 'O torneio já está cheio.',
                ], 400);
            }

            $lockedUser = User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $fee = (int) $tournament->entry_fee;

            if ($lockedUser->coins_balance < $fee) {
                return response()->json([
                    'message' => 'Não tens moedas suficientes para a inscrição.',
                ], 400);
            }

            if ($fee > 0) {
                $lockedUser->decrement('coins_balance', $fee);
                $tournament->increment('prize_pool', $fee);

                CoinTransaction::create([
                    'user_id' => $lockedUser->id,
                    'coin_transaction_type_id' => TournamentService::entryTransactionTypeId(),
                    'coins' => -$fee,
                    'transaction_datetime' => now(),
                ]);
            }

            $tournament->players()->attach($lockedUser->id);

            $playerCount = $tournament->players()->count();
            $started = false;

            if ($playerCount >= (int) $tournament->max_players) {
                $tournament = TournamentService::start($tournament);
                $started = true;
            } else {
                $tournamentId = $tournament->id;
                DB::afterCommit(function () use ($tournamentId) {
                    WebSocketService::broadcast([
                        'tournamentId' => $tournamentId,
                        'event' => 'tournament_updated',
                    ]);
                });
            }

            return response()->json([
                'message' => $started
                    ? 'Inscrição realizada! O torneio encheu e já começou!'
                    : 'Inscrição realizada com sucesso!',
                'coins_deducted' => $fee,
                'new_balance' => (int) $lockedUser->fresh()->coins_balance,
                'tournament' => $this->formatTournament($tournament),
            ]);
        });
    }

    // Sair de um torneio ainda aberto (com reembolso)
    public function leave(Request $request, Tournament $tournament)
    {
        $user = $request->user();

        if ($user->is_guest) {
            return response()->json([
                'message' => 'Ação inválida para convidados.',
            ], 403);
        }

        return DB::transaction(function () use ($tournament, $user) {
            $tournament = Tournament::whereKey($tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tournament->status !== 'open') {
                return response()->json([
                    'message' => 'Só podes sair de um torneio antes de começar.',
                ], 400);
            }

            if (!$tournament->players()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'message' => 'Não estás inscrito neste torneio.',
                ], 400);
            }

            $tournament->players()->detach($user->id);

            $fee = (int) $tournament->entry_fee;
            if ($fee > 0) {
                TournamentService::refundUser($user, $fee);
                $tournament->prize_pool = max(0, (int) $tournament->prize_pool - $fee);
                $tournament->save();
            }

            $tournamentId = $tournament->id;
            DB::afterCommit(function () use ($tournamentId) {
                WebSocketService::broadcast([
                    'tournamentId' => $tournamentId,
                    'event' => 'tournament_updated',
                ]);
            });

            return response()->json([
                'message' => $fee > 0
                    ? "Saíste do torneio. Foram devolvidas {$fee} moedas."
                    : 'Saíste do torneio.',
                'coins_refunded' => $fee,
                'new_balance' => (int) User::findOrFail($user->id)->coins_balance,
                'tournament' => $this->formatTournament($tournament),
            ]);
        });
    }

    // Cancelar torneio aberto (apenas admin, reembolsa todos os inscritos)
    public function cancel(Request $request, Tournament $tournament)
    {
        if ($request->user()->type !== 'A' || $request->user()->is_guest) {
            return response()->json([
                'message' => 'Não tens permissões para cancelar torneios.',
            ], 403);
        }

        return DB::transaction(function () use ($tournament) {
            $tournament = Tournament::whereKey($tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tournament->status !== 'open') {
                return response()->json([
                    'message' => 'Só é possível cancelar torneios ainda abertos.',
                ], 400);
            }

            $players = $tournament->players()->get();
            $fee = (int) $tournament->entry_fee;

            if ($fee > 0) {
                foreach ($players as $player) {
                    TournamentService::refundUser($player, $fee);
                }
            }

            $tournament->update([
                'status' => 'cancelled',
                'prize_pool' => 0,
                'ended_at' => now(),
            ]);

            $tournamentId = $tournament->id;
            DB::afterCommit(function () use ($tournamentId) {
                WebSocketService::broadcast([
                    'tournamentId' => $tournamentId,
                    'event' => 'tournament_cancelled',
                ]);
            });

            return response()->json([
                'message' => 'Torneio cancelado e inscrições reembolsadas.',
                'refunded_players' => $players->count(),
                'tournament' => $this->formatTournament($tournament),
            ]);
        });
    }

    private function formatTournament(Tournament $tournament): array
    {
        $tournament->load([
            'creator:id,name',
            'winner:id,name',
            'players:id,name,rank_points',
            'games' => fn ($q) => $q
                ->select(
                    'id',
                    'tournament_id',
                    'round',
                    'player1_user_id',
                    'player2_user_id',
                    'winner_user_id',
                    'loser_user_id',
                    'is_draw',
                    'status',
                    'end_reason'
                )
                ->with([
                    'player1:id,name,rank_points',
                    'player2:id,name,rank_points',
                ])
                ->orderBy('id'),
        ])->loadCount('players');

        $data = $tournament->toArray();
        $gamesById = $tournament->games->keyBy('id');
        $playersById = $tournament->players->keyBy('id');
        $bracket = $tournament->bracket;

        $rounds = [];
        if (is_array($bracket) && isset($bracket['rounds']) && is_array($bracket['rounds'])) {
            foreach ($bracket['rounds'] as $round) {
                $matches = [];
                foreach ($round['matches'] ?? [] as $match) {
                    $currentGameId = $match['current_game_id'] ?? null;
                    $currentGame = $currentGameId ? $gamesById->get($currentGameId) : null;

                    $previousGames = [];
                    foreach ($match['game_ids'] ?? [] as $gId) {
                        if ((int) $gId === (int) $currentGameId) {
                            continue;
                        }
                        $prev = $gamesById->get($gId);
                        if ($prev) {
                            $previousGames[] = $prev->toArray();
                        }
                    }

                    $matches[] = [
                        'slot' => $match['slot'] ?? 0,
                        'player1' => $playersById->get($match['player1_id'] ?? null)?->only(['id', 'name', 'rank_points']),
                        'player2' => $playersById->get($match['player2_id'] ?? null)?->only(['id', 'name', 'rank_points']),
                        'winner_id' => $match['winner_id'] ?? null,
                        'status' => $match['status'] ?? 'playing',
                        'decided_by_tiebreak' => (bool) (
                            $match['decided_by_tiebreak']
                            ?? ($currentGame?->is_draw && !empty($match['winner_id']))
                        ),
                        'current_game_id' => $currentGameId,
                        'game' => $currentGame?->toArray(),
                        'previous_games' => $previousGames,
                    ];
                }

                $rounds[] = [
                    'number' => $round['number'] ?? 1,
                    'matches' => $matches,
                ];
            }
        }

        $data['total_rounds'] = (int) ($bracket['total_rounds'] ?? log(max(2, (int) $tournament->max_players), 2));
        $data['rounds'] = $rounds;

        return $data;
    }
}