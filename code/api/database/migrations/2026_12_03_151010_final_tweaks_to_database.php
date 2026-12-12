<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Torneios (Prémios e Chaves)
        Schema::table('tournaments', function (Blueprint $table) {
            $table->integer('prize_pool')->default(0)->after('entry_fee');
            $table->json('bracket')->nullable()->after('status'); 
        });

        // 2. Compras/Levantamentos (Distinguir Depósito de Levantamento)
        Schema::table('coin_purchases', function (Blueprint $table) {
            $table->string('type')->default('deposit')->after('user_id'); 
        });

        // 3. Auditoria (Obrigatório para os Admins)
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users');
            $table->string('action'); 
            $table->string('target_type'); 
            $table->unsignedBigInteger('target_id');
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        
        Schema::table('coin_purchases', function (Blueprint $table) {
            $table->dropColumn('type');
        });
        
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['prize_pool', 'bracket']);
        });
    }
};