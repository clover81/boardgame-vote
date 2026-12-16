<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameCollection;
use App\Services\GameCollectionMembershipService;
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
            'bgg_expansion_ids' => ['prohibited'],
            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collection_ids.*' => [
                'integer',
                'distinct',
            ],
        ], [
            'bgg_expansion_ids.prohibited' => 'Esta acción solo añade el juego. Puedes gestionar sus expansiones desde la ficha si tienes permiso de edición.',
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
        $added = DB::transaction(function () use ($request, $game, $collectionIds) {
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);
            $lockedGame->ensureActiveForCollections();

            return GameCollectionMembershipService::apply($lockedGame, (int) $request->user()->id, $collectionIds->all());
        });
        $message = ! $added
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

        DB::transaction(function () use ($request, $game, $ownedCollectionIds) {
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);
            $userId = (int) $request->user()->id;
            abort_unless($lockedGame->collections()->where('game_collections.created_by', $userId)->exists(), 403);
            $lockedGame->ensureActiveForCollections($ownedCollectionIds->all());

            GameCollectionMembershipService::apply($lockedGame, $userId, $ownedCollectionIds->all(), replace: true);
        });

        return back()->with(
            'success',
            'Colecciones del juego actualizadas.'
        );
    }
}
