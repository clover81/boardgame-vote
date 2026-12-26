<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Puntuaciones opcionales: una por participante en partidas competitivas y
 * una del equipo en cooperativas. Nulo significa «sin puntuación» (distinto
 * de cero); las partidas existentes quedan sin puntuación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('play_player', function (Blueprint $table) {
            $table->decimal('score', 10, 2)->nullable();
        });

        Schema::table('plays', function (Blueprint $table) {
            $table->decimal('team_score', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('play_player', function (Blueprint $table) {
            $table->dropColumn('score');
        });

        Schema::table('plays', function (Blueprint $table) {
            $table->dropColumn('team_score');
        });
    }
};
