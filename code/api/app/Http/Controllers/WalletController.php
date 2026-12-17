<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\Payments\PaymentGatewayService;
use App\Models\CoinPurchase;
use Illuminate\Support\Facades\Validator;
use App\Models\Setting;
use App\Models\CoinTransaction;

class WalletController extends Controller
{
    protected $gateway;

    public function __construct(PaymentGatewayService $gateway)
    {
        $this->gateway = $gateway;
    }

    public function deposit(Request $request)
    {
        $user = $request->user();

        // NOVO: guests não podem usar a carteira
        if ($user->is_guest) {
            return response()->json(['error' => 'Convidados não podem usar a carteira. Cria conta para isso.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'type' => 'required|in:MBWAY,PAYPAL,IBAN,MB,VISA',
            'value' => 'required|integer|min:1|max:99',
            'reference' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->type === 'MBWAY' && !preg_match('/^9\d{8}$/', $value))
                        $fail('MBWAY inválido.');
                    if ($request->type === 'PAYPAL' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                        $fail('Email PayPal inválido.');
                    if ($request->type === 'IBAN' && !preg_match('/^[A-Z]{2}\d{23}$/', $value))
                        $fail('IBAN inválido.');
                    if ($request->type === 'MB' && !preg_match('/^\d{5}-\d{9}$/', $value))
                        $fail('Referência MB inválida.');
                    if ($request->type === 'VISA' && !preg_match('/^4\d{15}$/', $value))
                        $fail('Cartão VISA inválido.');
                }
            ]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        $response = $this->gateway->deposit($validated);

        if (!$response || $response->failed()) {
            return response()->json([
                'error' => 'O Payment Gateway recusou a transação.',
                'details' => $response ? $response->json() : 'Erro de rede'
            ], 422);
        }

        $rawFee = Setting::where('key', 'platform_fee_percent')->value('value');
        $feePercent = ($rawFee !== null && $rawFee !== '') ? (float) $rawFee : 10.0;

        $rawRate = Setting::where('key', 'coins_per_euro')->value('value');
        $coinsPerEuro = ($rawRate !== null && $rawRate !== '') ? (int) $rawRate : 10;

        $euros = $validated['value'];
        $totalCoins = $euros * $coinsPerEuro;

        $feeCoins = (int) round($totalCoins * ($feePercent / 100));
        $netCoins = $totalCoins - $feeCoins;

        $transaction = CoinTransaction::create([
            'user_id' => $user->id,
            'coin_transaction_type_id' => 2,
            'coins' => $netCoins,
            'transaction_datetime' => now(),
        ]);

        CoinPurchase::create([
            'user_id' => $user->id,
            'coin_transaction_id' => $transaction->id,
            'type' => 'deposit',
            'euros' => $euros,
            'payment_type' => $validated['type'],
            'payment_reference' => $validated['reference'],
            'purchase_datetime' => now(),
            'custom' => [
                'fee_coins' => $feeCoins,
                'fee_percent' => $feePercent,
                'coins_per_euro' => $coinsPerEuro,
            ],
        ]);

        $user->coins_balance += $netCoins;
        $user->save();

        return response()->json([
            'message' => 'Depósito efetuado com sucesso.',
            'coins_added' => $netCoins,
            'fee_retained' => $feeCoins,
            'new_balance' => $user->coins_balance
        ], 200);
    }

    public function withdraw(Request $request)
    {
        $user = $request->user();

        // NOVO: guests não podem usar a carteira
        if ($user->is_guest) {
            return response()->json(['error' => 'Convidados não podem usar a carteira. Cria conta para isso.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'type' => 'required|in:MBWAY,PAYPAL,IBAN,MB,VISA',
            'value' => 'required|integer|min:1|max:99',
            'reference' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->type === 'MBWAY' && !preg_match('/^9\d{8}$/', $value))
                        $fail('MBWAY inválido.');
                    if ($request->type === 'PAYPAL' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                        $fail('Email PayPal inválido.');
                    if ($request->type === 'IBAN' && !preg_match('/^[A-Z]{2}\d{23}$/', $value))
                        $fail('IBAN inválido.');
                    if ($request->type === 'MB' && !preg_match('/^\d{5}-\d{9}$/', $value))
                        $fail('Referência MB inválida.');
                    if ($request->type === 'VISA' && !preg_match('/^4\d{15}$/', $value))
                        $fail('Cartão VISA inválido.');
                }
            ]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        $rawFee = Setting::where('key', 'platform_fee_percent')->value('value');
        $feePercent = ($rawFee !== null && $rawFee !== '') ? (float) $rawFee : 10.0;

        $rawRate = Setting::where('key', 'coins_per_euro')->value('value');
        $coinsPerEuro = ($rawRate !== null && $rawRate !== '') ? (int) $rawRate : 10;

        $euros = $validated['value'];
        $totalCoins = $euros * $coinsPerEuro;
        $feeCoins = (int) round($totalCoins * ($feePercent / 100));
        $totalToDeduct = $totalCoins + $feeCoins;

        if ($user->coins_balance < $totalToDeduct) {
            return response()->json(['error' => 'Saldo insuficiente na carteira.'], 400);
        }

        $response = $this->gateway->withdraw($validated);

        if (!$response || $response->failed()) {
            return response()->json([
                'error' => 'O Payment Gateway recusou o levantamento.',
                'details' => $response ? $response->json() : 'Erro de rede'
            ], 422);
        }

        $transaction = CoinTransaction::create([
            'user_id' => $user->id,
            'coin_transaction_type_id' => 7,
            'coins' => -$totalToDeduct,
            'transaction_datetime' => now(),
        ]);

        CoinPurchase::create([
            'user_id' => $user->id,
            'coin_transaction_id' => $transaction->id,
            'type' => 'withdraw',
            'euros' => $euros,
            'payment_type' => $validated['type'],
            'payment_reference' => $validated['reference'],
            'purchase_datetime' => now(),
            'custom' => [
                'fee_coins' => $feeCoins,
                'fee_percent' => $feePercent,
                'coins_per_euro' => $coinsPerEuro,
            ],
        ]);

        $user->coins_balance -= $totalToDeduct;
        $user->save();

        return response()->json([
            'message' => 'Levantamento efetuado com sucesso.',
            'coins_deducted' => $totalToDeduct,
            'fee_retained' => $feeCoins,
            'new_balance' => $user->coins_balance
        ], 200);
    }

    public function transactions(Request $request)
    {
        $user = $request->user();

        // NOVO: guests não têm transações — devolve lista vazia
        if ($user->is_guest) {
            return response()->json([]);
        }

        $transactions = \App\Models\CoinTransaction::with('type')
            ->where('user_id', $user->id)
            ->orderBy('transaction_datetime', 'desc')
            ->get();

        $purchases = \App\Models\CoinPurchase::where('user_id', $user->id)
            ->get()->keyBy('coin_transaction_id');

        $result = $transactions->map(function ($tx) use ($purchases) {
            $p = $purchases[$tx->id] ?? null;
            return [
                'id' => $tx->id,
                'datetime' => $tx->transaction_datetime,
                'coins' => $tx->coins,
                'type_name' => $tx->type->name ?? 'N/A',
                'type_code' => $tx->type->type ?? null,
                'euros' => $p->euros ?? null,
                'method' => $p->payment_type ?? null,
                'reference' => $p->payment_reference ?? null,
            ];
        });

        return response()->json($result);
    }
}