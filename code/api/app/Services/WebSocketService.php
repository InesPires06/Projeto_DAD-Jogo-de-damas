<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebSocketService
{
    public static function broadcast(array $payload): void
    {
        $url = rtrim(config('websockets.internal_url', 'http://localhost:3000'), '/') . '/broadcast-move';

        try {
            $response = Http::timeout(2)->post($url, $payload);

            if ($response->failed()) {
                Log::warning('WebSocket broadcast devolveu erro HTTP', [
                    'url' => $url,
                    'status' => $response->status(),
                    'event' => $payload['event'] ?? null,
                    'gameId' => $payload['gameId'] ?? null,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao comunicar com o servidor WebSocket', [
                'url' => $url,
                'event' => $payload['event'] ?? null,
                'gameId' => $payload['gameId'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}