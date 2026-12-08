<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite sigue utilizando las restricciones originales. Esta migración
        // refuerza el motor de producción y se valida con la suite MySQL.
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $inconsistent = DB::table('votes as v')
            ->join('poll_participants as p', 'p.id', '=', 'v.poll_participant_id')
            ->join('poll_candidates as c', 'c.id', '=', 'v.poll_candidate_id')
            ->where(function ($query) {
                $query->whereColumn('v.poll_id', '<>', 'p.poll_id')
                    ->orWhereColumn('v.poll_id', '<>', 'c.poll_id');
            })->exists();

        if ($inconsistent) {
            throw new RuntimeException('Existen votos de distintas votaciones. Revisar los datos antes de migrar.');
        }

        // Las operaciones DDL de MySQL confirman transacciones implícitamente.
        // Permitir reintentar la migración si falla después de crear un índice.
        if (! Schema::hasIndex('poll_participants', 'poll_participants_id_poll_unique')) {
            Schema::table('poll_participants', function (Blueprint $table) {
                $table->unique(['id', 'poll_id'], 'poll_participants_id_poll_unique');
            });
        }

        if (! Schema::hasIndex('poll_candidates', 'poll_candidates_id_poll_unique')) {
            Schema::table('poll_candidates', function (Blueprint $table) {
                $table->unique(['id', 'poll_id'], 'poll_candidates_id_poll_unique');
            });
        }

        $foreignKeys = array_column(Schema::getForeignKeys('votes'), 'name');
        $participantKey = in_array('votes_participant_poll_fk', $foreignKeys, true);
        $candidateKey = in_array('votes_candidate_poll_fk', $foreignKeys, true);

        if ($participantKey && $candidateKey) {
            return;
        }

        if ($participantKey || $candidateKey) {
            throw new RuntimeException('Las restricciones de coherencia de votos existen parcialmente. Revisar el esquema.');
        }

        // Un solo ALTER para las dos relaciones, sin desactivar las claves foráneas.
        DB::statement('ALTER TABLE votes
            ADD INDEX votes_participant_poll_idx (poll_participant_id, poll_id),
            ADD INDEX votes_candidate_poll_idx (poll_candidate_id, poll_id),
            ADD CONSTRAINT votes_participant_poll_fk
                FOREIGN KEY (poll_participant_id, poll_id)
                REFERENCES poll_participants (id, poll_id) ON DELETE CASCADE,
            ADD CONSTRAINT votes_candidate_poll_fk
                FOREIGN KEY (poll_candidate_id, poll_id)
                REFERENCES poll_candidates (id, poll_id) ON DELETE CASCADE');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $foreignKeys = array_column(Schema::getForeignKeys('votes'), 'name');

        foreach (['votes_participant_poll_fk', 'votes_candidate_poll_fk'] as $name) {
            if (in_array($name, $foreignKeys, true)) {
                Schema::table('votes', function (Blueprint $table) use ($name) {
                    $table->dropForeign($name);
                });
            }
        }

        // InnoDB puede sustituir el índice implícito de la FK original por el
        // compuesto. Restaurarlo antes de retirar el índice compuesto.
        if (! Schema::hasIndex('votes', ['poll_candidate_id'])) {
            Schema::table('votes', function (Blueprint $table) {
                $table->index('poll_candidate_id', 'votes_poll_candidate_id_foreign');
            });
        }

        foreach (['votes_participant_poll_idx', 'votes_candidate_poll_idx'] as $name) {
            if (Schema::hasIndex('votes', $name)) {
                Schema::table('votes', function (Blueprint $table) use ($name) {
                    $table->dropIndex($name);
                });
            }
        }

        foreach ([
            'poll_participants' => 'poll_participants_id_poll_unique',
            'poll_candidates' => 'poll_candidates_id_poll_unique',
        ] as $tableName => $indexName) {
            if (Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropUnique($indexName);
                });
            }
        }
    }
};
