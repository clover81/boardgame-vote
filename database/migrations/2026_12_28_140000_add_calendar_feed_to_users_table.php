<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Enlace personal de calendario («Mis sesiones en el calendario»). Solo
 * añade dos columnas vacías: el enlace no existe hasta que cada cuenta lo
 * crea. Se guarda cifrado para poder mostrarlo otra vez y, aparte, su huella
 * para encontrarlo sin descifrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('calendar_token')->nullable();
            $table->string('calendar_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['calendar_token_hash']);
            $table->dropColumn(['calendar_token', 'calendar_token_hash']);
        });
    }
};
