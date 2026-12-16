<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Game;
use App\Models\Setting;
use App\Models\CoinTransaction;
use App\Models\CoinPurchase;
use App\Models\AuditLog;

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
            'id', 'name', 'email', 'nickname', 'type',
            'coins_balance', 'rank_points', 'blocked', 'created_at'
        ]);

        return response()->json($users, 200);
    }

    public function ban(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->type === 'A') {
            return response()->json(['error' => 'Não podes banir um administrador.'], 400);
        }

        $user->blocked = true;
        $user->save();

        $user->tokens()->delete();

        AuditLog::create([
            'admin_id'    => $request->user()->id,
            'action'      => 'ban_user',
            'target_type' => 'user',
            'target_id'   => $user->id,
            'details'     => ['reason' => $request->input('reason', 'sem motivo')],
        ]);

        return response()->json(['message' => "Utilizador {$user->name} banido."], 200);
    }

    public function unban(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $user->blocked = false;
        $user->save();

        AuditLog::create([
            'admin_id'    => $request->user()->id,
            'action'      => 'unban_user',
            'target_type' => 'user',
            'target_id'   => $user->id,
            'details'     => [],
        ]);

        return response()->json(['message' => "Utilizador {$user->name} desbanido."], 200);
    }

    public function stats()
    {
        $totalUsers     = User::count();
        $totalPlayers   = User::where('type', 'P')->count();
        $totalAdmins    = User::where('type', 'A')->count();
        $blockedUsers   = User::where('blocked', true)->count();

        $totalGames     = Game::count();
        $activeGames    = Game::whereIn('status', ['Pending', 'Playing'])->count();
        $finishedGames  = Game::whereIn('status', ['Ended', 'finished'])->count();

        $totalCoins     = User::sum('coins_balance');
        $totalTransactions = CoinTransaction::count();

        $totalDepositsEuros   = CoinPurchase::where('type', 'deposit')->sum('euros');
        $totalWithdrawsEuros  = CoinPurchase::where('type', 'withdraw')->sum('euros');
        $platformFeeCoins     = ($totalDepositsEuros + $totalWithdrawsEuros) * 10 * 0.10;

        return response()->json([
            'users' => [
                'total'   => $totalUsers,
                'players' => $totalPlayers,
                'admins'  => $totalAdmins,
                'blocked' => $blockedUsers,
            ],
            'games' => [
                'total'    => $totalGames,
                'active'   => $activeGames,
                'finished' => $finishedGames,
            ],
            'coins' => [
                'in_circulation' => $totalCoins,
                'platform_fee'   => round($platformFeeCoins),
            ],
            'transactions' => [
                'total'          => $totalTransactions,
                'deposits_euros' => $totalDepositsEuros,
                'withdraws_euros'=> $totalWithdrawsEuros,
            ],
        ], 200);
    }

    public function getSettings()
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        // defaults para settings que podem ainda não existir na BD
        $settings['coins_per_euro']       = $settings['coins_per_euro']       ?? '10';
        $settings['platform_fee_percent'] = $settings['platform_fee_percent'] ?? '10';
        $settings['ranked_entry_fee']     = $settings['ranked_entry_fee']     ?? '5';
        $settings['welcome_bonus']        = $settings['welcome_bonus']        ?? '50';
        $settings['game_time_limit']      = $settings['game_time_limit']      ?? '600';

        return response()->json($settings, 200);
    }

    public function updateSettings(Request $request)
    {
        $allowed = [
            'platform_fee_percent',
            'coins_per_euro',
            'ranked_entry_fee',
            'welcome_bonus',
            'game_time_limit',
        ];

        $changes = [];
        foreach ($allowed as $key) {
            if ($request->has($key)) {
                Setting::updateOrCreate(
                    ['key' => $key],
                    ['value' => (string) $request->input($key)]
                );
                $changes[$key] = $request->input($key);
            }
        }

        AuditLog::create([
            'admin_id'    => $request->user()->id,
            'action'      => 'update_settings',
            'target_type' => 'settings',
            'target_id'   => 0,
            'details'     => $changes,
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
                'id'        => $tx->id,
                'datetime'  => $tx->transaction_datetime,
                'user'      => $tx->user->name ?? 'N/A',
                'email'     => $tx->user->email ?? 'N/A',
                'coins'     => $tx->coins,
                'type_name' => $tx->type->name ?? 'N/A',
                'euros'     => $p->euros ?? null,
                'method'    => $p->payment_type ?? null,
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