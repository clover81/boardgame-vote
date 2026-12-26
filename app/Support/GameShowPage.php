<?php

namespace App\Support;

use App\Models\Game;
use App\Services\GameCollectionMembershipService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ficha de un juego con sus colecciones y el historial de partidas del
 * usuario, paginado.
 */
final class GameShowPage
{
    public static function render(Request $request, Game $game): Response
    {
        GameAccess::authorize((int) $request->user()->id, $game);

        $userId = (int) $request->user()->id;

        $sharedGame = GameCollectionMembershipService::hasForeignGameReferences($game, $userId);

        $game->load([
            'idealPlayerCounts',

            'collections' => fn ($query) => $query
                ->where('game_collections.created_by', $userId)
                ->orderBy('name'),

            'expansions' => function ($query) {
                $query->orderBy(
                    'name'
                );
            },
        ]);

        $playerHistory = $game->plays()->where('created_by', $userId);
        $historySummary = (clone $playerHistory)
            ->selectRaw('COUNT(*) as total_plays, MAX(played_at) as last_played_at')
            ->toBase()
            ->first();
        $totalPlays = (int) $historySummary->total_plays;
        $perPage = 10;
        $lastPage = max(1, (int) ceil($totalPlays / $perPage));
        $requestedPage = filter_var($request->query('plays_page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $historyPage = min($requestedPage ?: 1, $lastPage);

        $plays = $playerHistory
            ->with(['players:id,name', 'expansion:id,name'])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->forPage($historyPage, $perPage)
            ->get(['id', 'played_at', 'notes', 'expansion_id', 'team_result', 'team_score']);

        return Inertia::render(
            'games/show',
            [
                'sharedGame' => $sharedGame,
                'globalFieldsReadOnly' => $sharedGame && ! $request->user()->canEditSharedCatalog(),
                'return_player_id' => GameReturn::playerId($request),
                'game' => [
                    'id' => $game->id,

                    'bgg_id' => $game->bgg_id,

                    'name' => $game->name,

                    'is_active' => (bool) $game->is_active,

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

                    'full_description' => $game->full_description,

                    'additional_information' => $game
                        ->additional_information,

                    'bgg_url' => $game->bgg_url,

                    'youtube_url' => $game->youtube_url,

                    'ideal_player_counts' => $game->catalogPlayerRange()['ideal_player_counts'],

                    'expansions' => $game
                        ->expansions
                        ->map(
                            fn ($expansion) => [
                                'id' => $expansion->id,

                                'bgg_id' => $expansion->bgg_id,

                                'name' => $expansion->name,

                                'image_url' => $expansion
                                    ->image_url,

                                'bgg_url' => $expansion
                                    ->bgg_url,

                                'youtube_url' => $expansion
                                    ->youtube_url,

                                'notes' => $expansion
                                    ->notes,

                                'is_active' => $expansion->is_active,
                            ]
                        )
                        ->values(),
                ],

                /*
            |--------------------------------------------------------------------------
            | MULTI-COLECCIÓN
            |--------------------------------------------------------------------------
            */

                'collections' => $game
                    ->collections
                    ->map(
                        fn ($collection) => [
                            'id' => $collection->id,

                            'name' => $collection->name,

                            'is_default' => $collection
                                ->is_default,
                        ]
                    )
                    ->values(),

                /*
            |--------------------------------------------------------------------------
            | HISTORIAL
            |--------------------------------------------------------------------------
            */

                // Estadísticas de puntos sobre todo el historial (no solo la
                // página visible). En un closure: al pasar de página del
                // historial no se recalculan.
                'score_stats' => fn (): ?array => GameScoreStatistics::for(
                    $game,
                    $userId,
                    $request->user()->self_player_id === null ? null : (int) $request->user()->self_player_id,
                ),

                'history' => [
                    'total_plays' => $totalPlays,
                    'last_played_at' => $historySummary->last_played_at === null
                        ? null
                        : substr((string) $historySummary->last_played_at, 0, 10),
                    'current_page' => $historyPage,
                    'last_page' => $lastPage,

                    'plays' => $plays
                        ->map(
                            function (
                                $play
                            ) {
                                return [
                                    'id' => $play->id,

                                    'played_at' => $play
                                        ->played_at
                                        ->format(
                                            'Y-m-d'
                                        ),

                                    'notes' => $play->notes,

                                    'team_result' => $play->team_result,

                                    'team_score' => PlayScores::present($play->team_score),

                                    'expansion' => $play
                                        ->expansion
                                        ? [
                                            'id' => $play
                                                ->expansion
                                                ->id,

                                            'name' => $play
                                                ->expansion
                                                ->name,
                                        ]
                                        : null,

                                    'players' => $play
                                        ->players
                                        ->map(
                                            fn (
                                                $player
                                            ) => [
                                                'id' => $player
                                                    ->id,

                                                'name' => $player
                                                    ->name,

                                                'is_winner' => $play->isIndividualWinner($player),

                                                'score' => PlayScores::participantScore($player),
                                            ]
                                        )
                                        ->values(),
                                ];
                            }
                        )
                        ->values(),
                ],
            ]
        );
    }
}
