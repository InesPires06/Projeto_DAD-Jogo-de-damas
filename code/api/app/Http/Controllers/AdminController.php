<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Game;
use App\Models\Setting;
use App\Models\CoinTransaction;
use App\Models\CoinPurchase;
use App\Models\AuditLog;
use App\Services\GameFinisher;
use App\Services\WebSocketService;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function users(Request $request)
    {
        $query = User::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nickname', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('id')->get([
            'id',
            'name',
            'email',
            'nickname',
            'type',
            'coins_balance',
            'rank_points',
            'blocked',
            'created_at'
        ]);

        return response()->json($users, 200);
    }

    public function ban(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $user = User::findOrFail($id);

        if ($user->type === 'A') {
            return response()->json(['error' => 'Não podes banir um administrador.'], 400);
        }

        $reason = trim((string) $request->input('reason', '')) ?: 'sem motivo';
        $wsEvents = [];

        DB::transaction(function () use ($user, $request, $reason, &$wsEvents) {
            $user->blocked = true;
            $user->save();

            $user->tokens()->delete();

            AuditLog::create([
                'admin_id' => $request->user()->id,
                'action' => 'ban_user',
                'target_type' => 'user',
                'target_id' => $user->id,
                'details' => ['reason' => $reason],
            ]);

            $activeGames = Game::whereIn('status', ['Pending', 'Playing'])
                ->where(function ($query) use ($user) {
                    $query->where('player1_user_id', $user->id)
                        ->orWhere('player2_user_id', $user->id);
                })
                ->lockForUpdate()
                ->get();

            foreach ($activeGames as $game) {
                if ($game->status === 'Pending') {
                    if ($game->game_type === 'ranked' && $game->stake > 0 && (int) $game->player1_user_id === (int) $user->id) {
                        $owner = User::whereKey($user->id)->lockForUpdate()->first();
                        GameFinisher::credit($owner, $game, (int) $game->stake);
                    }

                    $game->status = 'Interrupted';
                    $game->ended_at = now();
                    $game->save();

                    $wsEvents[] = [
                        'gameId' => $game->id,
                        'event' => 'game_cancelled',
                    ];
                } elseif ($game->status === 'Playing') {
                    $opponentId = ((int) $game->player1_user_id === (int) $user->id)
                        ? $game->player2_user_id
                        : $game->player1_user_id;

                    if (!$game->is_bot && $opponentId !== null) {
                        $game = GameFinisher::finish($game, $opponentId, 'resignation');

                        $wsEvents[] = [
                            'gameId' => $game->id,
                            'board_state' => $game->board_state,
                            'current_turn' => $game->current_turn,
                            'event' => 'game_over',
                            'winner_id' => $game->winner_user_id,
                            'end_reason' => 'resignation',
                        ];
                    } else {
                        $game->status = 'Interrupted';
                        $game->ended_at = now();
                        $game->save();

                        $wsEvents[] = [
                            'gameId' => $game->id,
                            'event' => 'game_cancelled',
                        ];
                    }
                }
            }
        });

        foreach ($wsEvents as $payload) {
            WebSocketService::broadcast($payload);
        }

        WebSocketService::broadcast([
            'event' => 'user_banned',
            'userId' => $user->id,
            'reason' => $reason,
        ]);

        return response()->json(['message' => "Utilizador {$user->name} banido."], 200);
    }

    public function unban(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $user->blocked = false;
        $user->save();

        AuditLog::create([
            'admin_id' => $request->user()->id,
            'action' => 'unban_user',
            'target_type' => 'user',
            'target_id' => $user->id,
            'details' => [],
        ]);

        return response()->json(['message' => "Utilizador {$user->name} desbanido."], 200);
    }

    public function stats()
    {
        $totalUsers = User::count();
        $totalPlayers = User::where('type', 'P')->count();
        $totalAdmins = User::where('type', 'A')->count();
        $blockedUsers = User::where('blocked', true)->count();

        $totalGames = Game::count();
        $activeGames = Game::whereIn('status', ['Pending', 'Playing'])->count();
        $finishedGames = Game::whereIn('status', ['Ended', 'finished'])->count();

        $totalCoins = User::sum('coins_balance');
        $totalTransactions = CoinTransaction::count();

        $totalDepositsEuros = CoinPurchase::where('type', 'deposit')->sum('euros');
        $totalWithdrawsEuros = CoinPurchase::where('type', 'withdraw')->sum('euros');

        $coinsPerEuro = (int) (Setting::where('key', 'coins_per_euro')->value('value') ?? 10);
        $feePercent = (float) (Setting::where('key', 'platform_fee_percent')->value('value') ?? 10.0);
        $platformFeeCoins = ($totalDepositsEuros + $totalWithdrawsEuros) * $coinsPerEuro * ($feePercent / 100);
        $totalUsers = User::count();
        $totalPlayers = User::where('type', 'P')->count();
        $totalAdmins = User::where('type', 'A')->count();
        $totalGuests = User::where('is_guest', true)->count();
        $blockedUsers = User::where('blocked', true)->count();

        $gamesByStatus = Game::selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pendingGames = (int) ($gamesByStatus['Pending'] ?? 0);
        $playingGames = (int) ($gamesByStatus['Playing'] ?? 0);
        $finishedGames = (int) ($gamesByStatus['Ended'] ?? 0);
        $interruptedGames = (int) ($gamesByStatus['Interrupted'] ?? 0);
        $activeGames = $pendingGames + $playingGames;
        $totalGames = (int) $gamesByStatus->sum();

        $totalCoins = (int) User::sum('coins_balance');

        $rawFee = Setting::where('key', 'platform_fee_percent')->value('value');
        $feePercent = ($rawFee !== null && $rawFee !== '') ? (float) $rawFee : 10.0;

        $rawRate = Setting::where('key', 'coins_per_euro')->value('value');
        $coinsPerEuro = ($rawRate !== null && $rawRate !== '') ? (int) $rawRate : 10;

        $purchases = CoinPurchase::all(['type', 'euros', 'custom']);
        $totalDepositsEuros = round((float) $purchases->where('type', 'deposit')->sum('euros'), 2);
        $totalWithdrawsEuros = round((float) $purchases->where('type', 'withdraw')->sum('euros'), 2);

        $platformFeeCoins = (int) $purchases->sum(function ($p) use ($coinsPerEuro, $feePercent) {
            if (is_array($p->custom) && isset($p->custom['fee_coins'])) {
                return (int) $p->custom['fee_coins'];
            }
            // Fallback para registos antigos sem snapshot da taxa em `custom`
            return (int) round(((float) $p->euros) * $coinsPerEuro * ($feePercent / 100));
        });

        $txByType = CoinTransaction::join(
            'coin_transaction_types',
            'coin_transactions.coin_transaction_type_id',
            '=',
            'coin_transaction_types.id'
        )
            ->selectRaw('coin_transaction_types.name, count(*) as total')
            ->groupBy('coin_transaction_types.name')
            ->pluck('total', 'name');

        $totalTransactions = (int) $txByType->sum();
        $depositsCount = (int) ($txByType['Coin purchase'] ?? 0);
        $withdrawsCount = (int) ($txByType['Withdraw'] ?? 0);
        $gameTxCount = (int) (($txByType['Game fee'] ?? 0) + ($txByType['Game payout'] ?? 0));
        $otherTxCount = $totalTransactions - $depositsCount - $withdrawsCount - $gameTxCount;

        return response()->json([
            'users' => [
                'total' => $totalUsers,
                'players' => $totalPlayers,
                'admins' => $totalAdmins,
                'blocked' => $blockedUsers,
            ],
            'games' => [
                'total' => $totalGames,
                'active' => $activeGames,
                'pending' => $pendingGames,
                'playing' => $playingGames,
                'finished' => $finishedGames,
                'interrupted' => $interruptedGames,
            ],
            'coins' => [
                'in_circulation' => $totalCoins,
                'platform_fee' => $platformFeeCoins,
                'fee_percent' => $feePercent,
                'coins_per_euro' => $coinsPerEuro,
            ],
            'transactions' => [
                'total' => $totalTransactions,
                'deposits_count' => $depositsCount,
                'withdraws_count' => $withdrawsCount,
                'games_count' => $gameTxCount,
                'other_count' => $otherTxCount,
                'deposits_euros' => $totalDepositsEuros,
                'withdraws_euros' => $totalWithdrawsEuros,
            ],
        ], 200);
    }

    public function getSettings()
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        // defaults para settings que podem ainda não existir na BD
        $settings['coins_per_euro'] = $settings['coins_per_euro'] ?? '10';
        $settings['platform_fee_percent'] = $settings['platform_fee_percent'] ?? '10';
        $settings['ranked_entry_fee'] = $settings['ranked_entry_fee'] ?? '5';
        $settings['welcome_bonus'] = $settings['welcome_bonus'] ?? '50';
        $settings['game_time_limit'] = $settings['game_time_limit'] ?? '600';

        return response()->json($settings, 200);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'platform_fee_percent' => 'sometimes|numeric|min:0|max:50',
            'coins_per_euro' => 'sometimes|integer|min:1|max:1000',
            'ranked_entry_fee' => 'sometimes|integer|min:0',
            'welcome_bonus' => 'sometimes|integer|min:0',
            'game_time_limit' => 'sometimes|integer|min:60',
        ], [
            'platform_fee_percent.min' => 'A taxa da plataforma não pode ser negativa.',
            'platform_fee_percent.max' => 'A taxa da plataforma não pode ultrapassar os 50%.',
            'platform_fee_percent.numeric' => 'A taxa da plataforma tem de ser um número válido.',
        ]);

        $changes = [];
        foreach ($validated as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => (string) $value]
            );
            $changes[$key] = $value;
        }

        AuditLog::create([
            'admin_id' => $request->user()->id,
            'action' => 'update_settings',
            'target_type' => 'settings',
            'target_id' => 0,
            'details' => $changes,
        ]);

        return response()->json([
            'message' => 'Configurações atualizadas.',
            'changes' => $changes,
        ], 200);
    }

    public function transactions(Request $request)
    {
        $transactions = CoinTransaction::with(['type', 'user:id,name,email'])
            ->orderBy('transaction_datetime', 'desc')
            ->limit(500)
            ->get();

        $purchases = CoinPurchase::all()->keyBy('coin_transaction_id');

        $result = $transactions->map(function ($tx) use ($purchases) {
            $p = $purchases[$tx->id] ?? null;
            return [
                'id' => $tx->id,
                'datetime' => $tx->transaction_datetime,
                'user' => $tx->user->name ?? 'N/A',
                'email' => $tx->user->email ?? 'N/A',
                'coins' => $tx->coins,
                'type_name' => $tx->type->name ?? 'N/A',
                'euros' => $p->euros ?? null,
                'method' => $p->payment_type ?? null,
                'reference' => $p->payment_reference ?? null,
            ];
        });

        return response()->json($result, 200);
    }

    public function auditLogs()
    {
        $logs = AuditLog::with(['admin:id,name,email'])
            ->orderBy('created_at', 'desc')
            ->limit(200)
            ->get();

        return response()->json($logs, 200);
    }
}