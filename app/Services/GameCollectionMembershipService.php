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
     * @param  array<int, int>|null  $expected
     */
    public static function apply(
        Game $game,
        int $userId,
        array $selected,
        bool $replace = false,
        ?array $expected = null
    ): bool {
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

        if ($expected !== null && (array_diff($expected, $current) !== [] || array_diff($current, $expected) !== [])) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Tus colecciones han cambiado desde que abriste la ficha. Recarga la página y revisa la selección.',
            ]);
        }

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

    /** Referencias que impiden modificar una ficha global desde otra cuenta. */
    public static function hasForeignGameReferences(Game $game, int $userId): bool
    {
        $collections = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $game->id)
            ->where('gc.created_by', '<>', $userId)
            ->selectRaw('1');

        // Una expansión puede seguir en una colección sin su juego base.
        $expansions = DB::table('expansions as e')
            ->join('game_collection_expansion as gce', 'gce.expansion_id', '=', 'e.id')
            ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
            ->where('e.game_id', $game->id)
            ->where('gc.created_by', '<>', $userId)
            ->selectRaw('1');

        $plays = DB::table('plays')
            ->where('game_id', $game->id)
            ->where(fn ($query) => $query->where('created_by', '<>', $userId)->orWhereNull('created_by'))
            ->selectRaw('1');

        $polls = DB::table('poll_candidates as pc')
            ->join('polls as p', 'p.id', '=', 'pc.poll_id')
            ->where('pc.game_id', $game->id)
            ->where(fn ($query) => $query->where('p.created_by', '<>', $userId)->orWhereNull('p.created_by'))
            ->selectRaw('1');

        return $collections->unionAll($expansions)->unionAll($plays)->unionAll($polls)->exists();
    }
}
