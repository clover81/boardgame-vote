<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Aviso a los confirmados el mismo día de la sesión, una sola vez. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->timestamp('day_reminder_sent_at')->nullable()->after('attendance_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('meetups', function (Blueprint $table) {
            $table->dropColumn('day_reminder_sent_at');
        });
    }
};
