<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GameCollectionMembershipController extends Controller
{
    public function attach(
        Request $request,
        Game $game
    ): RedirectResponse {
        // Solo se puede añadir un juego que ya es tuyo o una ficha compartida
        // de BGG. Los juegos creados a mano por otra cuenta son privados.
        abort_unless(
            $game->bgg_id !== null
                || $game->collections()
                    ->where('game_collections.created_by', $request->user()->id)
                    ->exists(),
            404
        );

        $validated = $request->validate([
            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collection_ids.*' => [
                'integer',
                'distinct',
            ],
        ]);

        $collectionIds = GameCollection::query()
            ->where('created_by', $request->user()->id)
            ->whereIn('id', $validated['collection_ids'])
            ->pluck('id');

        if ($collectionIds->count() !== count($validated['collection_ids'])) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Una de las colecciones seleccionadas no es válida.',
            ]);
        }

        /*
         * Solo añadimos. Nunca quitamos colecciones existentes.
         */
        $changes = DB::transaction(function () use ($game, $collectionIds) {
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);
            $lockedGame->ensureActiveForCollections();

            return $lockedGame->collections()->syncWithoutDetaching($collectionIds);
        });
        $message = $changes['attached'] === []
            ? 'El juego ya estaba en las colecciones seleccionadas.'
            : 'Juego añadido a las colecciones seleccionadas.';

        $back = $request->query('back');
        $parameters = ['game' => $game];
        if (is_string($back) && str_starts_with($back, '/games?')) {
            $parameters['back'] = $back;
        }

        return redirect()
            ->route('games.show', $parameters)
            ->with('success', $message);
    }

    public function update(
        Request $request,
        Game $game
    ): RedirectResponse {
        // Esta operación modifica las asociaciones existentes.
        // El juego debe pertenecer ya a una colección de esta cuenta.
        abort_unless(
            $game->collections()
                ->where('game_collections.created_by', $request->user()->id)
                ->exists(),
            403
        );

        $validated = $request->validate([
            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'collection_ids.*' => [
                'required',
                'integer',
                'distinct',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Colecciones que realmente pertenecen al usuario
        |--------------------------------------------------------------------------
        */

        $ownedCollectionIds =
            GameCollection::query()
                ->where(
                    'created_by',
                    $request->user()->id
                )
                ->whereIn(
                    'id',
                    $validated['collection_ids']
                )
                ->pluck('id');

        /*
         * Si ha llegado algún ID que no pertenece
         * al usuario, rechazamos la petición.
         */
        if (
            $ownedCollectionIds->count() !==
            count($validated['collection_ids'])
        ) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Una de las colecciones seleccionadas no es válida.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | IMPORTANTE
        |--------------------------------------------------------------------------
        |
        | No hacemos:
        |
        | $game->collections()->sync(...)
        |
        | porque en el futuro el mismo juego podría estar
        | también en colecciones pertenecientes a otros usuarios.
        |
        | Solo modificamos las relaciones del usuario actual.
        |
        */

        $allUserCollectionIds =
            GameCollection::query()
                ->where(
                    'created_by',
                    $request->user()->id
                )
                ->pluck('id');

        DB::transaction(function () use ($game, $allUserCollectionIds, $ownedCollectionIds) {
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);
            $lockedGame->ensureActiveForCollections($ownedCollectionIds->all());

            $lockedGame->collections()->detach($allUserCollectionIds->diff($ownedCollectionIds));
            if ($lockedGame->is_active) {
                $lockedGame->collections()->syncWithoutDetaching($ownedCollectionIds);
            }
        });

        return back()->with(
            'success',
            'Colecciones del juego actualizadas.'
        );
    }
}
