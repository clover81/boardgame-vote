<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GameCollectionMembershipService
{
    public const BUSY = 'Hay una sincronización de BGG pendiente o en curso en una de las colecciones afectadas. Espera a que termine y vuelve a intentarlo.';

    /**
     * El llamador mantiene bloqueado el juego dentro de la transacción de guardado.
     * El inicio de la sincronización escribe en la misma fila de la colección.
     *
     * @param  array<int, int>  $selected
     */
    public static function apply(Game $game, int $userId, array $selected, bool $replace = false): bool
    {
        $collections = GameCollection::query()
            ->where('created_by', $userId)
            ->where(function ($query) use ($game, $selected, $replace) {
                $query->whereIn('id', $selected);
                if ($replace) {
                    $query->orWhereHas('games', fn ($games) => $games->whereKey($game->id));
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'bgg_sync_status']);

        if (array_diff($selected, $collections->modelKeys()) !== []) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
            ]);
        }

        $current = DB::table('game_collection_game')
            ->where('game_id', $game->id)
            ->whereIn('game_collection_id', $collections->modelKeys())
            ->lockForUpdate()
            ->pluck('game_collection_id')->all();

        $toAttach = array_diff($selected, $current);
        $toDetach = $replace ? array_diff($current, $selected) : [];
        $affected = array_merge($toAttach, $toDetach);

        foreach ($collections as $collection) {
            if (in_array($collection->id, $affected, true) && self::busy($collection)) {
                throw ValidationException::withMessages(['collection_ids' => self::BUSY]);
            }
        }

        if ($toDetach !== []) {
            $game->collections()->detach($toDetach);
        }
        if ($toAttach !== []) {
            $game->collections()->attach($toAttach);
        }

        return $affected !== [];
    }

    public static function busy(GameCollection $collection): bool
    {
        return in_array($collection->bgg_sync_status, ['pending', 'running'], true);
    }

    // El borrado global también elimina vínculos de expansiones por cascada.
    public static function blocksDeletion(Game $game, ?int $expansionId = null): bool
    {
        return GameCollection::query()
            ->where(function ($query) use ($game, $expansionId) {
                $query->whereHas('expansions', function ($expansions) use ($game, $expansionId) {
                    $expansions->where('expansions.game_id', $game->id);
                    if ($expansionId !== null) {
                        $expansions->whereKey($expansionId);
                    }
                });
                if ($expansionId === null) {
                    $query->orWhereHas('games', fn ($games) => $games->whereKey($game->id));
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'bgg_sync_status'])
            ->contains(fn (GameCollection $collection) => self::busy($collection));
    }
}
