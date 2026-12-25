<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Cuándo se recordó al organizador registrar la partida: una sola vez por
 * sesión (si cambia el día, se vuelve a recordar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->timestamp('play_reminder_sent_at')->nullable()->after('day_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->dropColumn('play_reminder_sent_at');
        });
    }
};
