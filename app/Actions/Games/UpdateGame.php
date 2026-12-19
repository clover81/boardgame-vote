<?php

namespace App\Actions\Games;

use App\Models\Game;
use App\Models\User;
use App\Services\GameCollectionMembershipService;
use App\Support\BggGameLink;
use App\Support\GameAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda la edición de una ficha: sus colecciones y, si el usuario puede
 * modificarla, los datos globales del juego.
 */
final class UpdateGame
{
    /**
     * @param  array<string, mixed>  $validated  Campos de la ficha, sin colecciones ni jugadores ideales.
     * @param  array<int|string, mixed>  $idealPlayerCounts
     * @param  Collection<int, int>  $ownedCollectionIds
     * @param  array<string, mixed>  $snapshot  Versión y colecciones que tenía el formulario al abrirse.
     *
     * @throws ValidationException
     */
    public function handle(
        User $user,
        Game $game,
        array $validated,
        array $idealPlayerCounts,
        Collection $ownedCollectionIds,
        bool $globalFieldsReadOnly,
        array $snapshot,
    ): void {
        $userId = (int) $user->id;

        DB::transaction(function () use (
            $game,
            $validated,
            $idealPlayerCounts,
            $userId,
            $ownedCollectionIds,
            $globalFieldsReadOnly,
            $snapshot,
            $user
        ) {
            // No confiar en permisos ni datos leídos antes de adquirir el bloqueo.
            $game = Game::query()->lockForUpdate()->findOrFail($game->id);
            GameAccess::authorize($userId, $game);

            // Una ficha que pasó a ser compartida no puede recibir cambios globales.
            abort_if(
                ! $globalFieldsReadOnly
                && ! $user->canEditSharedCatalog()
                && GameCollectionMembershipService::hasForeignGameReferences($game, $userId),
                403
            );

            if (! $globalFieldsReadOnly && isset($snapshot['edit_version']) && $snapshot['edit_version'] !== $game->editVersion()) {
                throw ValidationException::withMessages([
                    'edit_version' => 'La ficha ha cambiado desde que la abriste. Copia tus cambios y recarga la página para revisarlos.',
                ]);
            }

            if (! $globalFieldsReadOnly && isset($validated['bgg_url']) && $validated['bgg_url'] !== $game->bgg_url) {
                // Comprobar la identidad actual sin vincular automáticamente al editar.
                BggGameLink::check($game->bgg_id, $validated['bgg_url']);
            }

            $game->ensureActiveForCollections($ownedCollectionIds->all());
            GameCollectionMembershipService::apply(
                $game,
                $userId,
                $ownedCollectionIds->all(),
                replace: true,
                expected: isset($snapshot['original_collection_ids']) ? array_map('intval', $snapshot['original_collection_ids']) : null,
            );

            if (! $globalFieldsReadOnly) {
                $modes = $validated['game_modes'];
                $validated['game_mode'] = in_array($game->game_mode, $modes, true)
                    ? $game->game_mode
                    : ($modes[0] ?? null);

                if (
                    array_key_exists('short_description', $validated)
                    && (string) $validated['short_description'] !== (string) $game->short_description
                ) {
                    $validated['description_source'] = 'manual';
                }

                $game->update($validated);

                $game->idealPlayerCounts()->delete();

                foreach ($idealPlayerCounts as $playerCount) {
                    $game->idealPlayerCounts()->create([
                        'player_count' => $playerCount,
                    ]);
                }
            }
        }, 3);
    }
}
