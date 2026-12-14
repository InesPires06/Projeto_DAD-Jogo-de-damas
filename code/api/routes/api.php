<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\WalletController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/login', [AuthController::class, 'login']);
Route::get('/ranking', [RankingController::class, 'index']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users/me', function (Request $request) {
        return $request->user();
    });
    Route::post('logout', [AuthController::class, 'logout']);

    // Wallet routes
    Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);

    // Game routes
    // listar e criar jogos
    Route::get('/games', [GameController::class, 'index']);
    Route::post('/games', [GameController::class, 'store']);
    Route::get('/games/{id}', [GameController::class, 'show']);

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
});