<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuándo se recordó a los invitados pendientes que el plazo para
     * confirmar está a punto de vencer. Se vacía si cambia el plazo.
     */
    public function up(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->timestamp('attendance_reminder_sent_at')->nullable()->after('response_deadline_at');
        });
    }

    public function down(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->dropColumn('attendance_reminder_sent_at');
        });
    }
};
