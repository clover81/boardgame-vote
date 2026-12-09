<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plazo opcional para votar. Al vencer, la votación se cierra sola si
     * hay algún voto completo; 4 horas antes se recuerda a quien falte.
     */
    public function up(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->timestamp('voting_deadline_at')->nullable()->after('status');
            $table->timestamp('voting_reminder_sent_at')->nullable()->after('voting_deadline_at');
            $table->timestamp('voting_deadline_notified_at')->nullable()->after('voting_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->dropColumn(['voting_deadline_at', 'voting_reminder_sent_at', 'voting_deadline_notified_at']);
        });
    }
};
