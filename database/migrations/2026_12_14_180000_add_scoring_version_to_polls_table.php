<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regla de desempate a puntos de cada votación:
 *  1 = gana el de más 1.ª opciones (la regla con la que se anunciaron las
 *      votaciones ya cerradas);
 *  2 = gana el de más 2.ª opciones (la actual).
 * Las cerradas conservan su resultado; las abiertas, los borradores y las
 * nuevas usan la regla actual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->unsignedTinyInteger('scoring_version')->default(2)->after('ranking_slots');
        });

        $this->keepAnnouncedResults();
    }

    /** Las votaciones ya cerradas se anunciaron con la regla 1. */
    public function keepAnnouncedResults(): void
    {
        DB::table('polls')->where('status', 'closed')->update(['scoring_version' => 1]);
    }

    public function down(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->dropColumn('scoring_version');
        });
    }
};
