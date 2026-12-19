<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Juegos que se proponen al crear una votación, ordenados para que salgan
 * primero los que el grupo menos conoce o lleva más tiempo sin jugar.
 */
final class PollGameRecommendations
{
    /**
     * @param  Collection<int, int>  $collectionIds
     * @param  Collection<int, int>  $playerIds
     * @return Collection<int, array{game_id: int, name: string, group_plays: int, familiar_players: int, selected_players: int, total_plays: int, last_group_played_at: string|null, last_selected_played_at: string|null, rank: int}>
     */
    public static function for(int $userId, Collection $collectionIds, Collection $playerIds): Collection
    {
        $playerCount =
            $playerIds->count();

        /*
    |--------------------------------------------------------------------------
    | JUEGOS COMPATIBLES
    |--------------------------------------------------------------------------
    */

        $games =
            Game::query()
                ->where(
                    'is_active',
                    true
                )
                ->where(
                    'min_players',
                    '<=',
                    $playerCount
                )
                ->where(
                    'max_players',
                    '>=',
                    $playerCount
                )
                ->whereHas(
                    'collections',
                    function ($query) use (
                        $collectionIds
                    ) {
                        $query->whereIn(
                            'game_collections.id',
                            $collectionIds
                        );
                    }
                )
                ->select(['id', 'name'])
                ->withCount(['plays as total_plays' => fn ($query) => $query
                    ->where('created_by', $userId)])
                ->get();

        if ($games->isEmpty()) {
            return collect();
        }

        // El registro play_player tiene una fila única por partida y jugador.
        // Primero contamos cuántos jugadores seleccionados coinciden en cada partida.
        $matches = DB::table('plays')
            ->join('play_player', 'play_player.play_id', '=', 'plays.id')
            ->where('plays.created_by', $userId)
            ->whereIntegerInRaw('plays.game_id', $games->modelKeys())
            ->whereIntegerInRaw('play_player.player_id', $playerIds->all())
            ->select(['plays.game_id', 'plays.id as play_id', 'plays.played_at', 'play_player.player_id'])
            ->selectRaw('COUNT(*) OVER (PARTITION BY plays.id) AS selected_count');

        $history = DB::query()
            ->fromSub($matches, 'matches')
            ->select('game_id')
            ->selectRaw('COUNT(DISTINCT player_id) AS familiar_players')
            ->selectRaw('COUNT(DISTINCT CASE WHEN selected_count = ? THEN play_id END) AS group_plays', [$playerCount])
            ->selectRaw('MAX(CASE WHEN selected_count = ? THEN played_at END) AS last_group_played_at', [$playerCount])
            ->selectRaw('MAX(played_at) AS last_selected_played_at')
            ->groupBy('game_id')
            ->get()
            ->keyBy('game_id');

        $recommendations = $games->map(function (Game $game) use ($history, $playerCount) {
            $playHistory = $history->get($game->id);

            return [
                'game_id' => $game->id,
                'name' => $game->name,
                'group_plays' => (int) ($playHistory->group_plays ?? 0),
                'familiar_players' => (int) ($playHistory->familiar_players ?? 0),
                'selected_players' => $playerCount,
                'total_plays' => (int) $game->getAttribute('total_plays'),
                'last_group_played_at' => $playHistory?->last_group_played_at
                    ? substr((string) $playHistory->last_group_played_at, 0, 10)
                    : null,
                'last_selected_played_at' => $playHistory?->last_selected_played_at
                    ? substr((string) $playHistory->last_selected_played_at, 0, 10)
                    : null,
            ];
        });

        /*
    |--------------------------------------------------------------------------
    | ORDEN EXPLICABLE
    |--------------------------------------------------------------------------
    |
    | 1. El grupo nunca lo ha jugado.
    | 2. Menos personas del grupo lo conocen.
    | 3. Lleva más tiempo sin jugarse.
    | 4. Menos partidas totales.
    | 5. Nombre.
    |
    */

        $recommendations =
            $recommendations
                ->sort(
                    function (
                        array $a,
                        array $b
                    ) {
                        /*
                     * Nunca jugado por el grupo.
                     */
                        $aNever =
                            $a['group_plays'] === 0;

                        $bNever =
                            $b['group_plays'] === 0;

                        if (
                            $aNever !==
                            $bNever
                        ) {
                            return $aNever
                                ? -1
                                : 1;
                        }

                        /*
                     * Menos personas lo conocen.
                     */
                        if (
                            $a['familiar_players']
                            !==
                            $b['familiar_players']
                        ) {
                            return
                                $a['familiar_players']
                                <=>
                                $b['familiar_players'];
                        }

                        /*
                     * Fecha relevante.
                     */
                        $aDate =
                            $a['last_group_played_at']
                            ??
                            $a['last_selected_played_at'];

                        $bDate =
                            $b['last_group_played_at']
                            ??
                            $b['last_selected_played_at'];

                        /*
                     * Nunca jugado por nadie
                     * seleccionado.
                     */
                        if (
                            $aDate === null &&
                            $bDate !== null
                        ) {
                            return -1;
                        }

                        if (
                            $aDate !== null &&
                            $bDate === null
                        ) {
                            return 1;
                        }

                        if ($aDate !== $bDate) {
                            /*
                         * Fecha más antigua primero.
                         */
                            return strcmp(
                                $aDate,
                                $bDate
                            );
                        }

                        /*
                     * Menos repetido.
                     */
                        if (
                            $a['total_plays']
                            !==
                            $b['total_plays']
                        ) {
                            return
                                $a['total_plays']
                                <=>
                                $b['total_plays'];
                        }

                        return strcasecmp(
                            $a['name'],
                            $b['name']
                        );
                    }
                )
                ->values()
                ->map(
                    function (
                        array $game,
                        int $index
                    ) {
                        return [
                            ...$game,

                            'rank' => $index + 1,
                        ];
                    }
                );

        return $recommendations;
    }
}
