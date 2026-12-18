<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\CoinTransaction;
use App\Models\CoinTransactionType;

class TournamentController extends Controller
{
    // Listar torneios
    public function index()
    {
        return response()->json(
            Tournament::with('creator')
                ->withCount('players')
                ->get()
        );
    }

    // Consultar um torneio
    public function show(Tournament $tournament)
    {
        return response()->json(
            $tournament->load('players', 'creator', 'winner')
                ->loadCount('players')
        );
    }

    // Criar torneio
    public function store(Request $request)
    {
        if ($request->user()->type !== 'A') {
            return response()->json([
                'message' => 'Não tens permissões para criar torneios.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'entry_fee' => 'required|integer|min:0',
            'max_players' => 'required|integer|in:4,8,16',
        ]);

        $tournament = Tournament::create([
            'name' => $validated['name'],
            'entry_fee' => $validated['entry_fee'],
            'max_players' => $validated['max_players'],
            'status' => 'open',
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Torneio criado com sucesso!',
            'tournament' => $tournament,
        ], 201);
    }

    // Inscrever jogador num torneio
    public function join(Request $request, Tournament $tournament)
    {
        $user = $request->user();

        if ($user->is_guest) {
            return response()->json([
                'message' => 'Tens de ter uma conta para participar.'
            ], 403);
        }

        return DB::transaction(function () use ($tournament, $user) {

            $tournament = Tournament::whereKey($tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tournament->status !== 'open') {
                return response()->json([
                    'message' => 'Este torneio já não aceita inscrições.'
                ], 400);
            }

            if ($tournament->players()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'message' => 'Já estás inscrito neste torneio.'
                ], 400);
            }

            if ($tournament->players()->count() >= $tournament->max_players) {
                return response()->json([
                    'message' => 'O torneio já está cheio.'
                ], 400);
            }

            $user = $user->newQuery()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $fee = $tournament->entry_fee;

            if ($user->coins_balance < $fee) {
                return response()->json([
                    'message' => 'Não tens moedas suficientes para a inscrição.'
                ], 400);
            }

            // Descontar moedas
            if ($fee > 0) {
                $user->decrement('coins_balance', $fee);

                // Registar transação na carteira
                // Substituir pelo ID do tipo de transação de inscrição
                CoinTransaction::create([
                    'user_id' => $user->id,
                    'coin_transaction_type_id' => CoinTransactionType::where('name', 'Tournament entry')
                        ->where('type', 'D')
                        ->value('id'),
                    'coins' => -$fee,
                    'transaction_datetime' => now(),
                ]);
            }

            // Inscrever jogador
            $tournament->players()->attach($user->id);

            // Atualizar estado do torneio
            $playerCount = $tournament->players()->count();

            if ($playerCount >= $tournament->max_players) {
                $tournament->update([
                    'status' => 'full'
                ]);
            }

            return response()->json([
                'message' => 'Inscrição realizada com sucesso!',
                'coins_deducted' => $fee,
                'new_balance' => $user->fresh()->coins_balance,
                'tournament' => $tournament->load('players')
                    ->loadCount('players'),
            ]);
        });
    }
}