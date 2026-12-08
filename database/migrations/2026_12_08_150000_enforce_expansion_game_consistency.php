<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (['plays', 'poll_candidates'] as $tableName) {
            if (DB::table($tableName.' as child')
                ->join('expansions as e', 'e.id', '=', 'child.expansion_id')
                ->whereColumn('child.game_id', '<>', 'e.game_id')
                ->exists()) {
                throw new RuntimeException('Expansiones incoherentes en '.$tableName.'. Revisar antes de migrar.');
            }
        }

        if (! Schema::hasIndex('expansions', 'expansions_id_game_unique')) {
            Schema::table('expansions', function (Blueprint $table) {
                $table->unique(['id', 'game_id'], 'expansions_id_game_unique');
            });
        }

        foreach (['plays', 'poll_candidates'] as $tableName) {
            $foreign = $tableName.'_expansion_game_fk';
            $index = $tableName.'_expansion_game_idx';
            $original = $tableName.'_expansion_id_foreign';

            // DDL de MySQL no es transaccional entre sentencias. Crear primero
            // la nueva protección permite reintentar sin dejar referencias libres.
            if (! $this->hasForeign($tableName, $foreign)) {
                if (! Schema::hasIndex($tableName, $index)) {
                    Schema::table($tableName, function (Blueprint $table) use ($index) {
                        $table->index(['expansion_id', 'game_id'], $index);
                    });
                }

                Schema::table($tableName, function (Blueprint $table) use ($foreign) {
                    $table->foreign(['expansion_id', 'game_id'], $foreign)
                        ->references(['id', 'game_id'])->on('expansions')
                        ->restrictOnDelete()->restrictOnUpdate();
                });
            }

            // SET NULL en una FK compuesta anularía también game_id. El
            // controlador ya desvincula expansion_id antes del borrado.
            if ($this->hasForeign($tableName, $original)) {
                Schema::table($tableName, function (Blueprint $table) use ($original) {
                    $table->dropForeign($original);
                });
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (['plays', 'poll_candidates'] as $tableName) {
            $foreign = $tableName.'_expansion_game_fk';
            $index = $tableName.'_expansion_game_idx';
            $original = $tableName.'_expansion_id_foreign';

            // Restaurar la FK original antes de retirar la compuesta.
            if (! $this->hasForeign($tableName, $original)) {
                if (! Schema::hasIndex($tableName, ['expansion_id'])) {
                    Schema::table($tableName, function (Blueprint $table) use ($original) {
                        $table->index('expansion_id', $original);
                    });
                }

                Schema::table($tableName, function (Blueprint $table) use ($original) {
                    $table->foreign('expansion_id', $original)
                        ->references('id')->on('expansions')->nullOnDelete();
                });
            }

            if ($this->hasForeign($tableName, $foreign)) {
                Schema::table($tableName, function (Blueprint $table) use ($foreign) {
                    $table->dropForeign($foreign);
                });
            }

            // InnoDB puede utilizar el índice compuesto para la FK original.
            if (! Schema::hasIndex($tableName, ['expansion_id'])) {
                Schema::table($tableName, function (Blueprint $table) use ($original) {
                    $table->index('expansion_id', $original);
                });
            }

            if (Schema::hasIndex($tableName, $index)) {
                Schema::table($tableName, function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        if (Schema::hasIndex('expansions', 'expansions_id_game_unique')) {
            Schema::table('expansions', function (Blueprint $table) {
                $table->dropUnique('expansions_id_game_unique');
            });
        }
    }

    private function hasForeign(string $tableName, string $name): bool
    {
        return in_array($name, array_column(Schema::getForeignKeys($tableName), 'name'), true);
    }
};
