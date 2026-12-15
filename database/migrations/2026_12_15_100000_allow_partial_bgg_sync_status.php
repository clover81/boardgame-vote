<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo estado de sincronización BGG: «partial», una parada ordenada con
 * juegos aún por añadir (tiempo máximo o tope de lotes). En MySQL hay que
 * ampliar la restricción CHECK del estado.
 */
return new class extends Migration
{
    private const NAME = 'collections_bgg_status_check';

    public function up(): void
    {
        $this->replaceCheck("bgg_sync_status IN ('idle', 'pending', 'running', 'completed', 'partial', 'failed')");
    }

    public function down(): void
    {
        // El estado anterior más cercano: había que volver a sincronizar.
        DB::table('game_collections')
            ->where('bgg_sync_status', 'partial')
            ->update(['bgg_sync_status' => 'failed']);

        $this->replaceCheck("bgg_sync_status IN ('idle', 'pending', 'running', 'completed', 'failed')");
    }

    private function replaceCheck(string $condition): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'game_collections')
            ->where('CONSTRAINT_NAME', self::NAME)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->exists();

        if ($exists) {
            DB::statement('ALTER TABLE `game_collections` DROP CHECK `'.self::NAME.'`');
        }

        DB::statement('ALTER TABLE `game_collections` ADD CONSTRAINT `'.self::NAME."` CHECK ({$condition})");
    }
};
