<?php
use App\Http\Controllers\UserGamesController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\WalletController;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;

// Public routes
Route::post('/login', [AuthController::class, 'login']);
Route::get('/ranking', [RankingController::class, 'index']);
// Registration route
Route::post('/register', [AuthController::class, 'register']);

// listar e criar jogos
Route::get('/games', [GameController::class, 'index']);
Route::get('/games/{id}', [GameController::class, 'show']);

// Guest route
Route::post('/guest', [AuthController::class, 'guest']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users/me', function (Request $request) {
        return $request->user();
    });
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('/users/me/games', [UserGamesController::class, 'index']);

    // Settings route
    Route::get('/settings', function () {
        $defaults = [
            'coins_per_euro' => 10,
            'platform_fee_percent' => 10,
            'ranked_entry_fee' => 5,
            'welcome_bonus' => 50,
        ];
        $saved = Setting::whereIn('key', array_keys($defaults))->pluck('value', 'key');

        return response()->json([
            'coins_per_euro'       => (int) ($saved['coins_per_euro'] ?? $defaults['coins_per_euro']),
            'platform_fee_percent' => (float) ($saved['platform_fee_percent'] ?? $defaults['platform_fee_percent']),
            'ranked_entry_fee'     => (int) ($saved['ranked_entry_fee'] ?? $defaults['ranked_entry_fee']),
            'welcome_bonus'        => (int) ($saved['welcome_bonus'] ?? $defaults['welcome_bonus']),
        ]);
    });

    // Wallet routes
    Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);

    // Game routes
    Route::post('/games', [GameController::class, 'store']);

    // entrar e cancelar
    Route::post('/games/{id}/join', [GameController::class, 'join']);
    Route::delete('/games/{id}', [GameController::class, 'cancel']);

    // jogadas
    Route::post('/games/{id}/move', [GameController::class, 'move']);
    Route::post('/games/{id}/valid-moves', [GameController::class, 'validMoves']);

    // desistir
    Route::post('/games/{id}/resign', [GameController::class, 'resign']);

    // empate
    Route::post('/games/{id}/offer-draw', [GameController::class, 'offerDraw']);
    Route::post('/games/{id}/respond-draw', [GameController::class, 'respondDraw']);

    // admin routes
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users/{id}/ban', [AdminController::class, 'ban']);
        Route::post('/users/{id}/unban', [AdminController::class, 'unban']);
        Route::get('/stats', [AdminController::class, 'stats']);
        Route::get('/settings', [AdminController::class, 'getSettings']);
        Route::put('/settings', [AdminController::class, 'updateSettings']);
        Route::get('/transactions', [AdminController::class, 'transactions']);
        Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
    });

    //time limit route
    Route::post('/games/{id}/check-timeout', [GameController::class, 'checkTimeout']);
});