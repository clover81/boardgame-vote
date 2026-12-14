<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una expansión informativa (añadida a mano a la ficha del juego) se muestra
 * en los catálogos aunque no esté en ninguna colección. Una expansión que ha
 * llegado a una colección deja de serlo: si después se retira de todas, no
 * debe volver a aparecer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expansions', function (Blueprint $table) {
            $table->boolean('is_informational')->default(true)->after('is_active');
        });

        $this->classifyExisting();
    }

    /**
     * Las que están en alguna colección no son informativas. Las que no están
     * en ninguna conservan su visibilidad actual: no se puede saber si se
     * añadieron a mano o si se retiraron de una colección.
     */
    public function classifyExisting(): void
    {
        DB::table('expansions')
            ->whereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('game_collection_expansion')
                ->whereColumn('expansion_id', 'expansions.id'))
            ->update(['is_informational' => false]);
    }

    public function down(): void
    {
        Schema::table('expansions', function (Blueprint $table) {
            $table->dropColumn('is_informational');
        });
    }
};
