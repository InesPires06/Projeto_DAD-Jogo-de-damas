<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('coin_transaction_types')
            ->where('name', 'Tournament entry')
            ->where('type', 'D')
            ->exists();

        if (!$exists) {
            DB::table('coin_transaction_types')->insert([
                'name' => 'Tournament entry',
                'type' => 'D',
            ]);
        }
    }

    public function down(): void
    {
        DB::table('coin_transaction_types')
            ->where('name', 'Tournament entry')
            ->where('type', 'D')
            ->delete();
    }
};