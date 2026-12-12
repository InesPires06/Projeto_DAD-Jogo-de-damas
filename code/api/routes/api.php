<?php

use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GameController;
use App\Http\Controllers\WalletController;


// Public routes
Route::post('/login', [AuthController::class, 'login']);


// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users/me', function (Request $request) {
        return $request->user();
    });
    Route::post('logout', [AuthController::class, 'logout']);


    // Wallet routes
    Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw']);


    // Game routes
    Route::get('/games', [GameController::class, 'index']);           // Listar jogos no Lobby
    Route::post('/games', [GameController::class, 'store']);          // Criar Jogo ("+ Criar Jogo")
    Route::get('/games/{id}', [GameController::class, 'show']);       // Ver o estado de um jogo
    Route::post('/games/{id}/join', [GameController::class, 'join']); // Entrar num jogo ("Entrar no Jogo")
    Route::post('/games/{id}/move', [GameController::class, 'move']); // Fazer um movimento no tabuleiro
    Route::post('/games/{id}/resign', [GameController::class, 'resign']); // Desistir do jogo
    Route::post('/games/{id}/valid-moves', [GameController::class, 'validMoves']); //Mostrar movimentos válidos para uma peça selecionada
});
