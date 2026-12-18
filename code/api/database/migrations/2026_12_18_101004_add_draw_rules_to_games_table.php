<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->json('position_hashes')->nullable()->after('moves');
            $table->boolean('forcada_active')->default(false)->after('moves_without_pawn');
            $table->integer('forcada_count')->default(0)->after('forcada_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['position_hashes', 'forcada_active', 'forcada_count']);
        });
    }
};
