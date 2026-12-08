<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // No corregir automáticamente posibles datos históricos.
        $duplicates = DB::table('game_collections')
            ->select('created_by')
            ->where('is_default', '<>', 0)
            ->groupBy('created_by')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Hay usuarios con varias colecciones predeterminadas. Revisar antes de migrar.'
            );
        }

        if (! $this->indexExists()) {
            DB::statement('CREATE UNIQUE INDEX game_collections_one_default_per_owner
                ON game_collections (
                    created_by,
                    (CASE WHEN is_default <> 0 THEN 1 ELSE NULL END)
                )');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if ($this->indexExists()) {
            DB::statement(
                'DROP INDEX game_collections_one_default_per_owner ON game_collections'
            );
        }
    }

    private function indexExists(): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'game_collections')
            ->where('INDEX_NAME', 'game_collections_one_default_per_owner')
            ->exists();
    }
};
