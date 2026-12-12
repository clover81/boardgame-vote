<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un mismo móvil puede recibir avisos como invitado (jugador) y con su
 * cuenta (usuario). Sigue habiendo una fila por móvil: así no se duplican.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('player_id')->nullable()->change();
            $table->foreignId('user_id')->nullable()->after('player_id')->constrained('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('push_subscriptions')->whereNull('player_id')->delete();

        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->unsignedBigInteger('player_id')->nullable(false)->change();
        });
    }
};
