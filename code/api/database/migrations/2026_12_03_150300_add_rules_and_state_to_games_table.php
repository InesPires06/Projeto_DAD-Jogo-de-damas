
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // 1. Estado atual do tabuleiro (JSON com as peças nas posições)
            // Essencial para jogos em tempo real (WebSockets)
            $table->json('board_state')->nullable()->after('moves');
            
            // 2. Gestão de Tempo (em segundos, ex: 600 = 10 minutos)
            $table->integer('time_left_p1')->default(600)->after('status');
            $table->integer('time_left_p2')->default(600)->after('time_left_p1');
            
            // 3. Contadores para Regras de Empate
            $table->integer('moves_without_capture')->default(0)->after('time_left_p2');
            $table->integer('moves_without_pawn')->default(0)->after('moves_without_capture');
            
            // 4. Controlo de turnos (1 = Jogador 1, 2 = Jogador 2)
            // Se o servidor for abaixo, precisa de saber de quem é a vez.
            $table->integer('current_turn')->default(1)->after('board_state');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn([
                'board_state', 
                'current_turn', 
                'time_left_p1', 
                'time_left_p2', 
                'moves_without_capture', 
                'moves_without_pawn'
            ]);
        });
    }
};