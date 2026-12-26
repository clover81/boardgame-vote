<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Reenviar el formulario de un jugador nuevo (doble toque, reintento tras
 * perder la conexión) no debe crearlo dos veces. Como en partidas y
 * votaciones: una clave por formulario, única por organizador. Dos
 * jugadores distintos pueden seguir llamándose igual.
 *
 * En producción (MySQL 8):
 * - Se aplica con `php artisan migrate --force` antes de que el código nuevo
 *   atienda peticiones: ese código guarda la clave al crear jugadores.
 * - Los jugadores existentes quedan con la clave a NULL; no hay que
 *   rellenar nada (el índice único admite varios NULL).
 * - Añadir la columna es instantáneo y el índice se crea en línea, sin
 *   bloquear lecturas ni escrituras: con 20 000 jugadores tarda ~0,2 s.
 * - Se deshace con `php artisan migrate:rollback --step=1`.
 * - Comprobada con tests/Scripts/players-submission-key-migration.sh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->uuid('submission_key')->nullable();
            $table->unique(['created_by', 'submission_key'], 'players_submission_owner_unique');
        });
    }

    public function down(): void
    {
        // MySQL quita en silencio el índice que creó para la clave foránea de
        // created_by cuando otro índice empieza por esa columna, y después no
        // deja borrar el nuevo: se devuelve el original antes de quitarlo.
        $restoreForeignIndex = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            && ! collect(Schema::getIndexes('players'))->contains(
                fn (array $index) => $index['name'] !== 'players_submission_owner_unique'
                    && ($index['columns'][0] ?? null) === 'created_by',
            );

        Schema::table('players', function (Blueprint $table) use ($restoreForeignIndex) {
            if ($restoreForeignIndex) {
                $table->index('created_by', 'players_created_by_foreign');
            }
            $table->dropUnique('players_submission_owner_unique');
            $table->dropColumn('submission_key');
        });
    }
};
