<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            // Huella del enlace de avisos pendiente; se borra al usarlo.
            $table->char('alerts_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropUnique(['alerts_token_hash']);
            $table->dropColumn('alerts_token_hash');
        });
    }
};
