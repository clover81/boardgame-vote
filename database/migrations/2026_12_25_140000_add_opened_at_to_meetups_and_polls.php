<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Cuándo se abrió cada sesión y cada votación: sin plazo, el recordatorio
 * sale contando desde ahí. Las que ya están abiertas cuentan desde ahora,
 * para que al desplegar no salgan todos los recordatorios de golpe.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['meetups', 'polls'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->timestamp('opened_at')->nullable();
            });
        }

        DB::table('meetups')->where('status', 'open')->update(['opened_at' => now()]);
        DB::table('polls')->where('status', 'open')->update(['opened_at' => now()]);
    }

    public function down(): void
    {
        foreach (['meetups', 'polls'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('opened_at');
            });
        }
    }
};
