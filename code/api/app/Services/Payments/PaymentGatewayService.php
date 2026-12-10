<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentGatewayService
{
    protected string $baseUrl = 'https://dad-payments-api.vercel.app';

    public function deposit(array $data)
    {
        return $this->sendRequest('/api/payments', $data);
    }

    public function withdraw(array $data)
    {
        return $this->sendRequest('/api/withdraws', $data);
    }

    private function sendRequest(string $endpoint, array $data)
    {
        try {
            // withoutVerifying() ignora o erro de certificado SSL que acontece no Windows local
            return Http::withoutVerifying()->post($this->baseUrl . $endpoint, [
                'type' => $data['type'],
                'reference' => $data['reference'],
                'value' => $data['value'],
            ]);
        } catch (\Exception $e) {
            // Regista o erro real no log para podermos ver o que falhou
            Log::error('Erro no Gateway: ' . $e->getMessage());
            return null;
        }
    }
}