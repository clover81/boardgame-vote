<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Reenviar el formulario de un jugador nuevo (doble toque, reintento tras
 * perder la conexión) no debe crearlo dos veces. Como en partidas y
 * votaciones: una clave por formulario, única por organizador. Dos
 * jugadores distintos pueden seguir llamándose igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->uuid('submission_key')->nullable();
            $table->unique(['created_by', 'submission_key'], 'players_submission_owner_unique');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropUnique('players_submission_owner_unique');
            $table->dropColumn('submission_key');
        });
    }
};
