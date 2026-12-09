<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            // El organizador decide los juegos sin votación: el enlace
            // personal salta directamente de la asistencia a la partida.
            $table->boolean('skip_voting')->default(false)->after('has_dinner');
        });
    }

    public function down(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->dropColumn('skip_voting');
        });
    }
};
