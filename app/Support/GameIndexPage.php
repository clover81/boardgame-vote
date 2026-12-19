<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Player;
use App\Models\Poll;
use App\Services\GroupStatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Listado de los juegos del usuario con sus filtros.
 */
final class GameIndexPage
{
    public static function render(Request $request): Response
    {
        $userId = $request->user()->id;
        $collectionId = $request->integer('collection_id') ?: null;
        $requestedSearch = $request->input('q');
        $search = is_string($requestedSearch) ? trim($requestedSearch) : '';
        $playerCount = $request->integer('players') ?: null;

        $durationLimit = $request->integer('duration') ?: null;
        if (! in_array($durationLimit, [30, 60, 90, 120, 180], true)) {
            $durationLimit = null;
        }

        $difficulty = $request->query('difficulty', '');
        if (! in_array($difficulty, ['light', 'medium', 'heavy'], true)) {
            $difficulty = '';
        }

        $gameMode = $request->query('mode', '');

        // Filtrar por partidas propias, no por las de otros usuarios.
        $playedFilter = $request->query('played');
        if (! in_array($playedFilter, ['yes', 'no'], true)) {
            $playedFilter = null;
        }
        $requestedSort = $request->query('sort', 'name');
        $allowedSorts = ['name', 'name_desc', 'recent', 'most_played'];
        $sort = is_string($requestedSort) && in_array($requestedSort, $allowedSorts, true)
            ? $requestedSort
            : 'name';

        $allowedModes = [
            'competitive',
            'cooperative',
            'semi_cooperative',
            'solo',
            'unclassified',
        ];

        if (! in_array($gameMode, $allowedModes, true)) {
            $gameMode = '';
        }

        $collections = GameCollection::query()
            ->select(['id', 'name', 'is_default'])
            ->where('created_by', $userId)
            ->withCount([
                'games' => fn ($query) => $query
                    ->where('games.is_active', true),
            ])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $games = Game::query()
            ->select([
                'id',
                'name',
                'image_url',
                'min_players',
                'max_players',
                'min_playtime',
                'max_playtime',
                'complexity',
                'game_mode',
                'game_modes',
                'short_description',
                'bgg_id',
            ])
            ->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $userId))
            ->when($playedFilter === 'yes', fn ($query) => $query
                ->whereHas('plays', fn ($plays) => $plays
                    ->where('created_by', $userId)))
            ->when($playedFilter === 'no', fn ($query) => $query
                ->whereDoesntHave('plays', fn ($plays) => $plays
                    ->where('created_by', $userId)))
            ->when($collectionId, fn ($query, $collectionId) => $query
                ->whereHas('collections', fn ($collectionQuery) => $collectionQuery
                    ->where('game_collections.id', $collectionId)
                    ->where('game_collections.created_by', $userId)))
            ->when($playerCount, fn ($query, $players) => $query
                ->where('games.min_players', '>=', 1)
                ->where('games.min_players', '<=', $players)
                ->where('games.max_players', '>=', $players)
                ->whereHas('idealPlayerCounts', fn ($ideal) => $ideal
                    ->whereBetween('player_count', [1, 20])
                    ->where('player_count', $players)))
            ->when($durationLimit, fn ($query, $minutes) => $query
                ->where(fn ($duration) => $duration
                    ->where('max_playtime', '<=', $minutes)
                    ->orWhere(fn ($fallback) => $fallback
                        ->whereNull('max_playtime')
                        ->where('min_playtime', '<=', $minutes))))
            ->when($difficulty !== '', function ($query) use ($difficulty) {
                match ($difficulty) {
                    'light' => $query->where('complexity', '<=', 2),
                    'medium' => $query->where('complexity', '>', 2)->where('complexity', '<=', 3),
                    'heavy' => $query->where('complexity', '>', 3),
                    '' => null,
                };
            })
            ->when($gameMode !== '', function ($query) use ($gameMode) {
                // La clasificación antigua se usa únicamente cuando
                // no existe una lista de modalidades con contenido.
                $withoutExplicitModes = static fn ($builder) => $builder
                    ->whereNull('games.game_modes')
                    ->orWhereJsonLength('games.game_modes', 0);

                return $query->where(function ($modes) use ($gameMode, $withoutExplicitModes) {
                    $modes
                        ->whereJsonContains('games.game_modes', $gameMode)
                        ->orWhere(fn ($legacy) => $legacy
                            ->where($withoutExplicitModes)
                            ->where('games.game_mode', $gameMode));

                    // Si no hay clasificación, deducirla por
                    // el número máximo de jugadores.
                    if (in_array($gameMode, ['solo', 'unclassified'], true)) {
                        $modes->orWhere(fn ($fallback) => $fallback
                            ->where($withoutExplicitModes)
                            ->whereNull('games.game_mode')
                            ->where('games.max_players', $gameMode === 'solo' ? '=' : '>', 1));
                    }
                });
            })
            ->when($search !== '', fn ($query) => GameCatalogSearch::apply($query, $search))
            ->with([
                'idealPlayerCounts',
                'collections' => fn ($query) => $query
                    ->select(['game_collections.id', 'game_collections.name'])
                    ->where('game_collections.created_by', $userId)
                    ->orderBy('name'),
            ])
            ->withCount([
                'plays as total_plays' => fn ($query) => $query
                    ->where('created_by', $userId),
            ])
            ->withMax([
                'plays as last_played_at' => fn ($query) => $query
                    ->where('created_by', $userId),
            ], 'played_at')
            ->withCasts(['last_played_at' => 'date'])
            ->when($sort === 'recent', fn ($query) => $query
                ->orderByDesc('last_played_at'))
            ->when($sort === 'most_played', fn ($query) => $query
                ->orderByDesc('total_plays'))
            ->orderBy('name', $sort === 'name_desc' ? 'desc' : 'asc')
            ->get()
            ->map(fn (Game $game) => [
                'id' => $game->id,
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
                'short_description' => $game->short_description,
                'bgg_id' => $game->bgg_id,
                'ideal_player_counts' => $game->catalogPlayerRange()['ideal_player_counts'],
                'collections' => $game->collections
                    ->map(fn ($collection) => [
                        'id' => $collection->id,
                        'name' => $collection->name,
                    ])
                    ->values(),
                'total_plays' => (int) $game->getAttribute('total_plays'),
                'last_played_at' => $game->getAttribute('last_played_at')?->format('Y-m-d'),
            ])
            ->values();

        return Inertia::render('games/index', [
            'games' => $games,
            'collections' => $collections
                ->map(fn ($collection) => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'is_default' => $collection->is_default,
                    'games_count' => $collection->games_count,
                ])
                ->values(),
            'selected_collection_id' => $collectionId,
            'selected_played' => $playedFilter,
            // Amigo que no organiza: sin votaciones ni jugadores propios.
            'guestOnly' => ! Poll::query()->where('created_by', $request->user()->id)->exists()
                && ! Player::query()->where('created_by', $request->user()->id)->exists(),
            'groupCollections' => self::groupCollections($request),
            'filters' => [
                'q' => $search,
                'players' => $playerCount,
                'mode' => $gameMode,
                'duration' => $durationLimit,
                'difficulty' => $difficulty,
                'sort' => $sort,
            ],
        ]);
    }

    /**
     * Colecciones públicas del organizador del amigo, para quien aún no tiene
     * juegos propios: lo útil para él son los juegos del grupo.
     *
     * @return list<array{id: int, name: string, owner_name: string, games_count: int}>
     */
    private static function groupCollections(Request $request): array
    {
        $user = $request->user();
        $player = app(GroupStatisticsService::class)->linkedPlayer($user);

        if ($player === null || GameCollection::query()
            ->where('created_by', $user->id)
            ->whereHas('games')
            ->exists()) {
            return [];
        }

        return array_values(GameCollection::query()
            ->select(['id', 'name', 'created_by'])
            ->where('created_by', $player->created_by)
            ->where('is_public', true)
            ->with('creator:id,name')
            ->withCount(['games as games_count' => fn ($query) => $query->where('is_active', true)])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (GameCollection $collection) => [
                'id' => (int) $collection->id,
                'name' => (string) $collection->name,
                'owner_name' => (string) ($collection->creator->name ?? 'Usuario'),
                'games_count' => (int) $collection->getAttribute('games_count'),
            ])
            ->all());
    }
}
