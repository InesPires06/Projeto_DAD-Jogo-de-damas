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
        return response()->json([
            'coins_per_euro' => (int) (Setting::where('key', 'coins_per_euro')->value('value') ?: 10),
            'platform_fee_percent' => (float) (Setting::where('key', 'platform_fee_percent')->value('value') ?: 10),
            'ranked_entry_fee' => (int) (Setting::where('key', 'ranked_entry_fee')->value('value') ?: 5),
            'welcome_bonus' => (int) (Setting::where('key', 'welcome_bonus')->value('value') ?: 50),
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