<?php

namespace App\Support;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use Illuminate\Support\Facades\DB;

/**
 * Lecturas con bloqueo compartido para guardar algo que apunta a un juego o
 * a una expansión (partidas, candidatos) sin chocar con su borrado.
 *
 * Borrar un juego o una expansión los bloquea primero en exclusiva (orden
 * juego → expansión → vínculos con colecciones). Aquí se bloquean en el
 * mismo orden y en modo compartido, dentro de la transacción del guardado:
 * si el borrado va por delante, se espera a que termine y se ve que ya no
 * existen (las lecturas con bloqueo leen lo último confirmado, no la
 * instantánea de la transacción); si va por detrás, espera él y después ve
 * la partida o el candidato. Así nunca llega a fallar la clave foránea.
 */
final class GameLocks
{
    /**
     * Juegos que siguen existiendo, ya bloqueados.
     *
     * @param  array<int>  $gameIds
     * @return list<int>
     */
    public static function existing(array $gameIds): array
    {
        if ($gameIds === []) {
            return [];
        }

        return array_values(Game::query()->whereKey(array_values($gameIds))->orderBy('id')->sharedLock()
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * De esos juegos, los que siguen en alguna de las colecciones dadas (por
     * defecto, las del usuario), con sus vínculos bloqueados.
     *
     * @param  array<int>  $gameIds
     * @param  array<int>|null  $collectionIds
     * @return list<int>
     */
    public static function inCollections(int $userId, array $gameIds, ?array $collectionIds = null): array
    {
        $collectionIds ??= GameCollection::query()->where('created_by', $userId)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($gameIds === [] || $collectionIds === []) {
            return [];
        }

        return array_values(array_unique(DB::table('game_collection_game')
            ->whereIn('game_id', $gameIds)
            ->whereIn('game_collection_id', $collectionIds)
            ->orderBy('game_id')->orderBy('game_collection_id')
            ->sharedLock()
            ->pluck('game_id')->map(fn ($id): int => (int) $id)->all()));
    }

    /** ¿Sigue existiendo la expansión de ese juego? Queda bloqueada. */
    public static function expansion(int $expansionId, int $gameId): bool
    {
        return Expansion::query()->whereKey($expansionId)->where('game_id', $gameId)
            ->sharedLock()->exists();
    }
}
