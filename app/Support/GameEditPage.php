<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameCollection;
use App\Services\GameCollectionMembershipService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario de edición de una ficha, con la versión que se abrió para
 * detectar cambios simultáneos.
 */
final class GameEditPage
{
    public static function render(Request $request, Game $game): Response
    {
        GameAccess::authorize((int) $request->user()->id, $game);

        $userId = (int) $request->user()->id;
        $sharedGame = GameCollectionMembershipService::hasForeignGameReferences($game, $userId);
        $globalFieldsReadOnly = $sharedGame && ! $request->user()->canEditSharedCatalog();

        $game->load([
            'idealPlayerCounts',
            'collections' => fn ($query) => $query
                ->where('game_collections.created_by', $userId),
            'expansions' => fn ($query) => $query->orderBy('name'),
        ]);

        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    $userId
                )
                ->orderByDesc(
                    'is_default'
                )
                ->orderBy('name')
                ->select(['id', 'name', 'is_default'])
                ->withCount([
                    'expansions as game_expansions_count' => fn ($query) => $query
                        ->where('expansions.game_id', $game->id),
                ])
                ->get();

        $gameCollectionIds = $game->collections->modelKeys();

        return Inertia::render(
            'games/edit',
            [
                'return_player_id' => GameReturn::playerId($request),
                'game' => [
                    'id' => $game->id,

                    'bgg_id' => $game->bgg_id,

                    'name' => $game->name,

                    'image_url' => $game->image_url,

                    'min_players' => $game->min_players,

                    'max_players' => $game->max_players,

                    'min_playtime' => $game->min_playtime,

                    'max_playtime' => $game->max_playtime,

                    'complexity' => $game->complexity,

                    'game_mode' => $game->game_mode,

                    'game_modes' => $game->game_modes
                    ?? ($game->game_mode ? [$game->game_mode] : []),

                    'short_description' => $game
                        ->short_description,

                    'additional_information' => $game
                        ->additional_information,

                    'bgg_url' => $game->bgg_url,

                    'youtube_url' => $game->youtube_url,

                    'ideal_player_counts' => $game
                        ->idealPlayerCounts
                        ->pluck(
                            'player_count'
                        )
                        ->values(),

                    'expansions' => $game->expansions
                        ->map(fn ($expansion) => [
                            'id' => $expansion->id,
                            'bgg_id' => $expansion->bgg_id,
                            'name' => $expansion->name,
                            'image_url' => $expansion->image_url,
                            'bgg_url' => $expansion->bgg_url,
                            'youtube_url' => $expansion->youtube_url,
                            'notes' => $expansion->notes,
                            'is_active' => $expansion->is_active,
                        ])
                        ->values(),
                ],

                'collections' => $collections,

                'game_collection_ids' => $gameCollectionIds,
                'linkedEditVersion' => $request->session()->get('bgg_link_version.'.$game->id),
                'editVersion' => $globalFieldsReadOnly ? 'collections' : $game->editVersion(),

                'globalFieldsReadOnly' => $globalFieldsReadOnly,
                'sharedGame' => $sharedGame,
            ]
        );
    }
}
