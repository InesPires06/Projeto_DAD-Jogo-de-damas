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
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:MBWAY,PAYPAL,IBAN,MB,VISA', //type: Accepts one of these values: "MBWAY", "PAYPAL", "IBAN", "MB", and "VISA"
            'value' => 'required|integer|min:1|max:99', //value: Accepts any positive integer from 1 to 99 – (e.g., 3 is valid; 3.01 is invalid).
            'reference' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->type === 'MBWAY' && !preg_match('/^9\d{8}$/', $value))
                        $fail('MBWAY inválido.'); //MBWAY: 9 digits starting with 9 (e.g., "915785345")
                    if ($request->type === 'PAYPAL' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                        $fail('Email PayPal inválido.'); //PAYPAL: A valid email (e.g., "john.doe@gmail.com")
                    if ($request->type === 'IBAN' && !preg_match('/^[A-Z]{2}\d{23}$/', $value))
                        $fail('IBAN inválido.'); //IBAN: 2 letters followed by 23 digits (e.g., "PT50123456781234567812349")
                    if ($request->type === 'MB' && !preg_match('/^\d{5}-\d{9}$/', $value))
                        $fail('Referência MB inválida.'); //MB: 5 digits (entity number), a hyphen ("-"), and 9 digits (e.g.,"45634-123456789").
                    if ($request->type === 'VISA' && !preg_match('/^4\d{15}$/', $value))
                        $fail('Cartão VISA inválido.'); //VISA: 16 digits starting with 4 (e.g., "4321567812345678").
                }
            ]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
            /* If the request is invalid (e.g., bad
            payload, unrecognized reference, value over the limit), it returns the status code 422
            Unprocessable Entity with error details. */
        }

        $validated = $validator->validated();
        $user = $request->user(); // Utilizador autenticado pelo token

        $response = $this->gateway->deposit($validated);

        if (!$response || $response->failed()) {
            return response()->json([
                'error' => 'O Payment Gateway recusou a transação.',
                'details' => $response ? $response->json() : 'Erro de rede'
            ], 422);
            /* If the request is invalid (e.g., bad
            payload, unrecognized reference, value over the limit), it returns the status code 422
            Unprocessable Entity with error details. */
        }

        // Calculo da taxa (10%) e conversão
        $feePercent = (float) (Setting::where('key', 'platform_fee_percent')->value('value') ?? 10.0);
        $coinsPerEuro = (int) (Setting::where('key', 'coins_per_euro')->value('value') ?? 10);

        $euros = $validated['value'];
        $totalCoins = $euros * $coinsPerEuro;

        $feeCoins =  (int) round($totalCoins * ($feePercent / 100));
        $netCoins = $totalCoins - $feeCoins;

        $transaction = CoinTransaction::create([
            'user_id' => $user->id,
            'coin_transaction_type_id' => 2,
            'coins' => $netCoins, // Valor positivo
            'transaction_datetime' => now(),
        ]);

        // Registo na tabela coin_purchases
        CoinPurchase::create([
            'user_id' => $user->id,
            'coin_transaction_id' => $transaction->id,
            'type' => 'deposit',
            'euros' => $euros,
            'payment_type' => $validated['type'],
            'payment_reference' => $validated['reference'],
            'purchase_datetime' => now(),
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
        $user = $request->user();

        $feePercent = (float) (Setting::where('key', 'platform_fee_percent')->value('value') ?? 10.0);
        $coinsPerEuro = (int) (Setting::where('key', 'coins_per_euro')->value('value') ?? 10);

        $euros = $validated['value'];
        $totalCoins = $euros * $coinsPerEuro;
        $feeCoins =  (int) round($totalCoins * ($feePercent / 100));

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
            'coin_transaction_type_id' => 7, // 7 = Withdraw 
            'coins' => -$totalToDeduct, // Valor negativo porque é a sair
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
                'type_name' => $tx->type->name ?? 'N/A',   // ← nome do tipo
                'type_code' => $tx->type->type ?? null,    // ← C ou D
                'euros' => $p->euros ?? null,
                'method' => $p->payment_type ?? null,
                'reference' => $p->payment_reference ?? null,
            ];
        });

        return response()->json($result);
    }
}