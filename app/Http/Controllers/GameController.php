<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Player;
use App\Models\Poll;
use App\Services\BggGameNumbers;
use App\Services\BggService;
use App\Services\GroupStatisticsService;
use App\Support\PollReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class GameController extends Controller
{
    public function show(
        Request $request,
        Game $game
    ): Response {
        $this->authorizeGame($request, $game);

        $userId = (int) $request->user()->id;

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
            ->get(['id', 'played_at', 'notes', 'expansion_id', 'team_result']);

        return Inertia::render(
            'games/show',
            [
                'return_player_id' => $this->gameReturnPlayerId($request),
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

                                                'is_winner' => (bool) $player->pivot->is_winner,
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

    public function edit(
        Request $request,
        Game $game
    ): Response {
        $this->authorizeGame($request, $game);

        $userId = (int) $request->user()->id;
        $sharedGame = $this->hasForeignGameReferences($game, $userId);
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
                ->get([
                    'id',
                    'name',
                    'is_default',
                ]);

        /*
     * Solo las colecciones de ESTE usuario
     * donde está incluido el juego.
     */
        $gameCollectionIds =
            $game
                ->collections()
                ->whereIn(
                    'game_collections.id',
                    $collections
                        ->pluck('id')
                )
                ->pluck(
                    'game_collections.id'
                )
                ->values();

        return Inertia::render(
            'games/edit',
            [
                'return_player_id' => $this->gameReturnPlayerId($request),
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

                'globalFieldsReadOnly' => $globalFieldsReadOnly,
                'sharedGame' => $sharedGame,
            ]
        );
    }

    public function update(Request $request, Game $game): RedirectResponse
    {
        $this->authorizeGame($request, $game);

        $userId = (int) $request->user()->id;

        $globalFieldsReadOnly = ! $request->user()->canEditSharedCatalog()
            && $this->hasForeignGameReferences($game, $userId);

        $validated = $request->validate($globalFieldsReadOnly
            ? [
                'collection_ids' => ['nullable', 'array'],
                'collection_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:game_collections,id',
                ],
            ]
            : [
                'name' => ['required', 'string', 'max:255'],

                'image_url' => ['nullable', 'url'],

                'min_players' => ['required', 'integer', 'min:1', 'max:255'],
                'max_players' => ['required', 'integer', 'min:1', 'max:255', 'gte:min_players'],

                'min_playtime' => ['nullable', 'integer', 'min:1', 'max:65535'],
                'max_playtime' => [
                    'nullable', 'integer', 'min:1', 'max:65535',
                    ...($request->filled('min_playtime') ? ['gte:min_playtime'] : []),
                ],

                'complexity' => ['nullable', 'numeric', 'between:1,5'],

                'game_modes' => [
                    'present',
                    'array',
                    'max:3',
                ],

                'game_modes.*' => [
                    'string',
                    'in:competitive,cooperative,semi_cooperative',
                    'distinct',
                ],

                'short_description' => ['nullable', 'string'],
                'additional_information' => ['nullable', 'string'],

                'bgg_url' => ['nullable', 'url'],
                'youtube_url' => ['nullable', 'url'],

                'ideal_player_counts' => ['present', 'array'],
                'ideal_player_counts.*' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:20',
                    'gte:min_players',
                    'lte:max_players',
                    'distinct',
                ],
                'collection_ids' => [
                    'nullable',
                    'array',
                ],
                'collection_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:game_collections,id',
                ],
            ]);

        $requestedCollectionIds = collect((array) ($validated['collection_ids'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $ownedCollectionIds = GameCollection::query()
            ->where('created_by', $userId)
            ->whereIn('id', $requestedCollectionIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        if ($ownedCollectionIds->count() !== $requestedCollectionIds->count()) {
            return back()->withErrors([
                'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
            ])->withInput();
        }

        $idealPlayerCounts = $validated['ideal_player_counts'] ?? [];

        unset($validated['ideal_player_counts'], $validated['collection_ids']);

        DB::transaction(function () use (
            $game,
            $validated,
            $idealPlayerCounts,
            $userId,
            $ownedCollectionIds,
            $globalFieldsReadOnly,
            $request
        ) {
            // No confiar en permisos ni datos leídos antes de adquirir el bloqueo.
            $game = Game::query()->lockForUpdate()->findOrFail($game->id);
            $this->authorizeGame($request, $game);

            // Una ficha que pasó a ser compartida no puede recibir cambios globales.
            abort_if(
                ! $globalFieldsReadOnly
                && ! $request->user()->canEditSharedCatalog()
                && $this->hasForeignGameReferences($game, $userId),
                403
            );

            $currentOwnedCollectionIds = GameCollection::query()
                ->where('created_by', $userId)
                ->whereIn('id', $ownedCollectionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            if ($currentOwnedCollectionIds->count() !== $ownedCollectionIds->count()) {
                throw ValidationException::withMessages([
                    'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
                ]);
            }

            $game->ensureActiveForCollections($currentOwnedCollectionIds->all());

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
            }

            /*
             * Solo modificamos las colecciones del usuario actual.
             * Conservamos las pertenencias a colecciones de otros usuarios.
             */
            $userCollectionIds = GameCollection::query()
                ->where('created_by', $userId)
                ->pluck('id');

            DB::table('game_collection_game')
                ->where('game_id', $game->id)
                ->whereIn('game_collection_id', $userCollectionIds)
                ->whereNotIn('game_collection_id', $ownedCollectionIds)
                ->delete();

            $rows = $ownedCollectionIds
                ->map(fn ($collectionId) => [
                    'game_id' => $game->id,
                    'game_collection_id' => $collectionId,
                ])
                ->all();

            if ($game->is_active && $rows) {
                DB::table('game_collection_game')->insertOrIgnore($rows);
            }

            if (! $globalFieldsReadOnly) {
                $game->idealPlayerCounts()->delete();

                foreach ($idealPlayerCounts as $playerCount) {
                    $game->idealPlayerCounts()->create([
                        'player_count' => $playerCount,
                    ]);
                }
            }
        }, 3);

        $returnUrl = $this->gamePollReturnUrl($request, $game);

        if ($returnUrl === null) {
            $playerId = $this->gameReturnPlayerId($request);
            if ($playerId !== null) {
                $returnUrl = route('players.show', $playerId);
            }
        }

        if ($returnUrl !== null) {
            return redirect()->to($returnUrl)->with(
                'success',
                $globalFieldsReadOnly
                    ? 'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
                    : 'Juego actualizado correctamente.'
            );
        }

        $returnRoute = match ($request->query('from')) {
            'history' => 'plays.index',
            'statistics' => 'statistics.index',
            default => null,
        };

        if ($returnRoute !== null) {
            return redirect()->route($returnRoute)->with(
                'success',
                $globalFieldsReadOnly
                    ? 'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
                    : 'Juego actualizado correctamente.'
            );
        }

        $filters = $this->gameListReturnFilters($request);

        if ($globalFieldsReadOnly) {
            return redirect()->route('games.index', $filters)->with(
                'success',
                'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
            );
        }

        return redirect()
            ->route('games.index', $filters)
            ->with('success', 'Juego actualizado correctamente.');
    }

    public function index(
        Request $request
    ): Response {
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
            ->when($search !== '', function ($query) use ($search) {
                $replacements = [
                    "'" => '', '‘' => '', '’' => '',
                    ',' => ' ', ':' => ' ', '.' => ' ', '!' => ' ', '?' => ' ',
                    '-' => ' ', '‐' => ' ', '‑' => ' ', '‒' => ' ',
                    '–' => ' ', '—' => ' ', '−' => ' ',
                ];
                $terms = preg_split(
                    '/\s+|(?<=\p{N})(?=\p{L})|(?<=\p{L})(?=\p{N})/u',
                    strtr($search, $replacements),
                    -1,
                    PREG_SPLIT_NO_EMPTY,
                );

                if ($terms === false || $terms === []) {
                    return;
                }

                $bindings = [];
                foreach ($replacements as $original => $replacement) {
                    $bindings[] = $original;
                    $bindings[] = $replacement;
                }

                $normalizedColumn = fn (bool $useDescription) => str_repeat('REPLACE(', count($replacements) + 2)
                    .($useDescription ? 'games.short_description' : 'games.name')
                    .str_repeat(', ?, ?)', count($replacements))
                    .", '  ', ' '), '  ', ' ')";

                $name = $normalizedColumn(false);
                $description = $normalizedColumn(true);

                // Priorizar los títulos que comienzan por la búsqueda.
                $prefix = implode(' ', $terms).'%';
                if ((clone $query)->whereRaw("$name LIKE ?", [...$bindings, $prefix])->exists()) {
                    $query->whereRaw("$name LIKE ?", [...$bindings, $prefix]);

                    return;
                }

                $titleQuery = clone $query;
                foreach ($terms as $term) {
                    $titleQuery->whereRaw("$name LIKE ?", [...$bindings, "%$term%"]);
                }

                if ($titleQuery->exists()) {
                    foreach ($terms as $term) {
                        $query->whereRaw("$name LIKE ?", [...$bindings, "%$term%"]);
                    }

                    return;
                }

                // Buscar también en la descripción si ningún título coincide.
                foreach ($terms as $term) {
                    $pattern = "%$term%";
                    $query->where(fn ($part) => $part
                        ->whereRaw("$name LIKE ?", [...$bindings, $pattern])
                        ->orWhereRaw("$description LIKE ?", [...$bindings, $pattern]));
                }
            })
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
            'groupCollections' => $this->groupCollections($request),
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
    private function groupCollections(Request $request): array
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

    public function create(Request $request): Response
    {
        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    request()->user()->id
                )
                ->orderByDesc(
                    'is_default'
                )
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                    'is_default',
                ]);

        /*
     * Al crear un juego dejamos marcada
     * automáticamente la colección principal.
     */
        $defaultCollectionIds =
            $collections
                ->where(
                    'is_default',
                    true
                )
                ->pluck('id')
                ->values();

        /*
     * Por seguridad, si por algún motivo
     * no hay principal usamos la primera.
     */
        if (
            $defaultCollectionIds->isEmpty() &&
            $collections->isNotEmpty()
        ) {
            $defaultCollectionIds =
                collect([
                    $collections
                        ->first()
                        ->id,
                ]);
        }

        $selectedCollection = $collections->firstWhere('id', $request->integer('collection_id'));
        if ($selectedCollection !== null) {
            $defaultCollectionIds = collect([$selectedCollection->id]);
        }

        return Inertia::render(
            'games/create',
            [
                'collections' => $collections,

                'default_collection_ids' => $defaultCollectionIds,
            ]
        );
    }

    public function detachCollection(
        Request $request,
        Game $game,
        GameCollection $collection
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        abort_unless($collection->created_by === $userId, 403);

        $belongs = DB::table('game_collection_game')
            ->where('game_id', $game->id)
            ->where('game_collection_id', $collection->id)
            ->exists();

        abort_unless($belongs, 404);

        DB::table('game_collection_game')
            ->where('game_id', $game->id)
            ->where('game_collection_id', $collection->id)
            ->delete();

        if ($this->userHasGame($userId, (int) $game->id)) {
            return back()->with('success', 'Juego eliminado de la colección.');
        }

        return redirect()
            ->route('games.index', $this->gameListReturnFilters($request))
            ->with('success', 'Juego eliminado de tu colección.');
    }

    public function destroy(
        Request $request,
        Game $game
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        $this->authorizeGame($request, $game);

        $blockedReason = DB::transaction(function () use ($request, $game, $userId): ?string {
            $current = Game::query()
                ->lockForUpdate()
                ->findOrFail($game->id);
            // Los vínculos de expansiones tienen su propia clave foránea.
            $current->expansions()->lockForUpdate()->get(['id']);
            $this->authorizeGame($request, $current);

            /*
             * El juego es global: solo podemos borrarlo si ninguna otra
             * cuenta lo tiene en sus colecciones.
             */
            $usedByAnotherUser = DB::table('game_collection_game as gcg')
                ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                ->where('gcg.game_id', $current->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();

            if ($usedByAnotherUser) {
                return 'Este juego también está siendo utilizado por otra colección. Puedes quitarlo de tus colecciones, pero no eliminarlo globalmente.';
            }

            // Las expansiones también pueden pertenecer a colecciones
            // ajenas aunque el juego base ya no figure en ellas.
            $hasForeignExpansionCollections = DB::table('expansions as e')
                ->join('game_collection_expansion as gce', 'gce.expansion_id', '=', 'e.id')
                ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
                ->where('e.game_id', $current->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();

            if ($hasForeignExpansionCollections) {
                return 'Este juego tiene expansiones vinculadas a colecciones de otra cuenta. Puedes quitarlo de tus colecciones, pero no eliminarlo globalmente.';
            }

            /*
             * No permitir eliminar un juego que tenga
             * partidas de otras cuentas o sin propietario.
             */
            $hasForeignPlays = DB::table('plays')
                ->where('game_id', $current->id)
                ->where(function ($query) use ($userId) {
                    $query->where('created_by', '<>', $userId)
                        ->orWhereNull('created_by');
                })
                ->exists();

            if ($hasForeignPlays) {
                return 'No puedes eliminar este juego porque tiene partidas históricas de otras cuentas. Puedes quitarlo de tus colecciones.';
            }

            /*
             * Impedir eliminar juegos que aparecen
             * en votaciones de otras cuentas.
             */
            $hasForeignPolls = DB::table('poll_candidates as pc')
                ->join('polls as p', 'p.id', '=', 'pc.poll_id')
                ->where('pc.game_id', $current->id)
                ->where('p.created_by', '<>', $userId)
                ->exists();

            if ($hasForeignPolls) {
                return 'No puedes eliminar este juego porque forma parte de votaciones de otras cuentas. Puedes quitarlo de tus colecciones.';
            }

            if (DB::table('plays')
                ->where('game_id', $current->id)
                ->exists()) {
                return 'No puedes eliminar este juego porque tiene partidas registradas. Puedes quitarlo de tus colecciones sin perder el historial.';
            }

            if (DB::table('poll_candidates')
                ->where('game_id', $current->id)
                ->exists()) {
                return 'No puedes eliminar este juego porque aparece en una votación. Puedes quitarlo de tus colecciones sin alterar sus resultados.';
            }

            // El juego nunca se ha utilizado: borrado permitido.
            $current->idealPlayerCounts()->delete();

            DB::table('game_collection_game')
                ->where('game_id', $current->id)
                ->delete();

            $current->expansions()->delete();
            $current->delete();

            return null;
        });

        if ($blockedReason !== null) {
            return back()->withErrors(['game' => $blockedReason]);
        }

        return redirect()
            ->route('games.index', $this->gameListReturnFilters($request))
            ->with('success', 'Juego eliminado definitivamente.');
    }

    public function store(
        Request $request,
        BggService $bggService
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],

            'image_url' => ['nullable', 'url'],

            'min_players' => ['required', 'integer', 'min:1', 'max:255'],
            'max_players' => ['required', 'integer', 'min:1', 'max:255', 'gte:min_players'],

            'min_playtime' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'max_playtime' => [
                'nullable', 'integer', 'min:1', 'max:65535',
                ...($request->filled('min_playtime') ? ['gte:min_playtime'] : []),
            ],

            'complexity' => ['nullable', 'numeric', 'between:1,5'],

            'game_modes' => [
                'present',
                'array',
                'max:3',
            ],

            'game_modes.*' => [
                'string',
                'in:competitive,cooperative,semi_cooperative',
                'distinct',
            ],

            'short_description' => ['nullable', 'string'],
            'additional_information' => ['nullable', 'string'],

            'bgg_url' => ['nullable', 'url'],
            'youtube_url' => ['nullable', 'url'],

            'ideal_player_counts' => ['present', 'array'],
            'ideal_player_counts.*' => [
                'required',
                'integer',
                'min:1',
                'max:20',
                'gte:min_players',
                'lte:max_players',
                'distinct',
            ],
            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collection_ids.*' => [
                'integer',
                'distinct',
            ],
            'bgg_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'bgg_expansion_ids' => [
                'nullable',
                'array',
            ],
            'bgg_expansion_ids.*' => [
                'integer',
                'distinct',
                'min:1',
            ],
        ]);

        $userId = (int) $request->user()->id;

        $requestedCollectionIds = collect((array) ($validated['collection_ids'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $ownedCollectionIds = GameCollection::query()
            ->where('created_by', $userId)
            ->whereIn('id', $requestedCollectionIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        if ($ownedCollectionIds->count() !== $requestedCollectionIds->count()) {
            return back()->withErrors([
                'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
            ])->withInput();
        }

        /*
        |--------------------------------------------------------------------------
        | EXTRAER BGG ID DE LA URL SI HACE FALTA
        |--------------------------------------------------------------------------
        */

        if (
            empty($validated['bgg_id']) &&
            ! empty($validated['bgg_url']) &&
            preg_match('#/boardgame/(\d+)#', $validated['bgg_url'], $matches)
        ) {
            $validated['bgg_id'] = (int) $matches[1];
        }

        /*
        |--------------------------------------------------------------------------
        | Evitar duplicados al importar desde BGG
        |--------------------------------------------------------------------------
        |
        | Primero buscamos por bgg_id. Después, por el nombre exacto de un
        | juego sin bgg_id perteneciente a las colecciones del usuario.
        |
        */

        $returnFilters = $this->gameListReturnFilters($request);
        $showQuery = $returnFilters === []
            ? []
            : ['back' => route('games.index', $returnFilters, false)];

        $bggId = isset($validated['bgg_id']) ? (int) $validated['bgg_id'] : null;

        if ($bggId) {
            $existingBggGame = Game::query()
                ->where('bgg_id', $bggId)
                ->first();

            if ($existingBggGame) {
                DB::transaction(function () use ($existingBggGame, $bggId, $ownedCollectionIds) {
                    $game = Game::query()->where('bgg_id', $bggId)->lockForUpdate()->findOrFail($existingBggGame->id);
                    $game->ensureActiveForCollections();
                    $this->attachGameToCollections($game, $ownedCollectionIds);
                });

                return redirect()
                    ->route('games.show', ['game' => $existingBggGame, ...$showQuery])
                    ->with('success', 'El juego ya estaba importado desde BGG y se ha añadido a tu colección.');
            }

            $legacyGame = Game::query()
                ->whereNull('bgg_id')
                ->where('name', trim($validated['name']))
                ->whereExists(function ($query) use ($userId) {
                    $query->select(DB::raw(1))
                        ->from('game_collection_game as gcg')
                        ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                        ->whereColumn('gcg.game_id', 'games.id')
                        ->where('gc.created_by', $userId);
                })
                ->first();

            if ($legacyGame) {
                // No vincular globalmente un juego usado por otra cuenta.
                $foreignGame = DB::table('game_collection_game as gcg')
                    ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                    ->where('gcg.game_id', $legacyGame->id)
                    ->where('gc.created_by', '<>', $userId)
                    ->exists();

                $foreignExpansion = DB::table('expansions as e')
                    ->join('game_collection_expansion as gce', 'gce.expansion_id', '=', 'e.id')
                    ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
                    ->where('e.game_id', $legacyGame->id)
                    ->where('gc.created_by', '<>', $userId)
                    ->exists();

                $foreignPlays = DB::table('plays')
                    ->where('game_id', $legacyGame->id)
                    ->where(function ($query) use ($userId) {
                        $query->where('created_by', '<>', $userId)
                            ->orWhereNull('created_by');
                    })
                    ->exists();

                $foreignPolls = DB::table('poll_candidates as pc')
                    ->join('polls as p', 'p.id', '=', 'pc.poll_id')
                    ->where('pc.game_id', $legacyGame->id)
                    ->where(function ($query) use ($userId) {
                        $query->where('p.created_by', '<>', $userId)
                            ->orWhereNull('p.created_by');
                    })
                    ->exists();

                if ($foreignGame || $foreignExpansion || $foreignPlays || $foreignPolls) {
                    return back()->withErrors([
                        'bgg_id' => 'Este juego está compartido con otra cuenta. No se puede modificar su vinculación BGG.',
                    ])->withInput();
                }

                DB::transaction(function () use (
                    $legacyGame,
                    $validated,
                    $bggId,
                    $ownedCollectionIds
                ) {
                    $legacyGame = Game::query()->whereNull('bgg_id')->lockForUpdate()->findOrFail($legacyGame->id);
                    $legacyGame->ensureActiveForCollections();
                    $legacyGame->bgg_id = $bggId;

                    // Rellenamos huecos sin sustituir datos introducidos manualmente.
                    foreach (['image_url', 'bgg_url'] as $field) {
                        if (! $legacyGame->{$field} && ! empty($validated[$field])) {
                            $legacyGame->{$field} = $validated[$field];
                        }
                    }

                    foreach (['min_players', 'max_players', 'complexity'] as $field) {
                        if ($legacyGame->{$field} === null) {
                            $legacyGame->{$field} = $validated[$field] ?? null;
                        }
                    }

                    $legacyGame->fill(BggGameNumbers::mergePlaytime(
                        $legacyGame->min_playtime,
                        $legacyGame->max_playtime,
                        $validated['min_playtime'] ?? null,
                        $validated['max_playtime'] ?? null
                    ));

                    $legacyGame->save();

                    $this->attachGameToCollections($legacyGame, $ownedCollectionIds);
                });

                return redirect()
                    ->route('games.show', ['game' => $legacyGame, ...$showQuery])
                    ->with('success', 'El juego que ya tenías se ha vinculado con BoardGameGeek.');
            }
        }

        /*
        |--------------------------------------------------------------------------
        | EXPANSIONES BGG SELECCIONADAS
        |--------------------------------------------------------------------------
        */

        $selectedBggExpansions = collect();

        if (! empty($validated['bgg_id']) && ! empty($validated['bgg_expansion_ids'])) {
            try {
                $availableBggExpansions = collect(
                    $bggService->expansionsForGame(
                        (int) $validated['bgg_id']
                    )
                )->keyBy('bgg_id');
            } catch (RuntimeException $exception) {
                report($exception);

                throw ValidationException::withMessages([
                    'bgg_expansion_ids' => 'No se han podido consultar las expansiones en BoardGameGeek.',
                ]);
            }

            $selectedBggExpansions = collect((array) $validated['bgg_expansion_ids'])
                ->map(fn ($id) => $availableBggExpansions->get((int) $id))
                ->filter()
                ->values();

            if ($selectedBggExpansions->count() !== count($validated['bgg_expansion_ids'])) {
                throw ValidationException::withMessages([
                    'bgg_expansion_ids' => 'Una de las expansiones seleccionadas no pertenece a este juego en BoardGameGeek.',
                ]);
            }
        }

        // Reutilizar exclusivamente los datos BGG ya consultados.
        // No hacemos otra petición externa durante el guardado.
        $bggDescription = null;

        if (
            $bggId &&
            trim((string) ($validated['short_description'] ?? '')) === ''
        ) {
            $cached = Cache::get("bgg-game-v2-{$bggId}");

            if (
                is_array($cached) &&
                (int) ($cached['bgg_id'] ?? 0) === $bggId
            ) {
                $description = strip_tags(
                    html_entity_decode(
                        (string) ($cached['description'] ?? ''),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    )
                );

                $description = trim(
                    preg_replace('/\s+/u', ' ', $description) ?? ''
                );

                if ($description !== '') {
                    $bggDescription = $description;
                }
            }
        }

        $game = DB::transaction(function () use (
            $validated,
            $ownedCollectionIds,
            $selectedBggExpansions,
            $bggDescription,
            $bggId,
            $userId
        ) {
            $game = Game::create([
                'bgg_id' => $validated['bgg_id'] ?? null,
                'name' => $validated['name'],
                'image_url' => $validated['image_url'] ?? null,
                'min_players' => $validated['min_players'],
                'max_players' => $validated['max_players'],
                'min_playtime' => $validated['min_playtime'] ?? null,
                'max_playtime' => $validated['max_playtime'] ?? null,
                'complexity' => $validated['complexity'] ?? null,
                'game_mode' => $validated['game_modes'][0] ?? null,
                'game_modes' => $validated['game_modes'],
                'short_description' => $bggDescription !== null
                    ? Str::limit($bggDescription, 240)
                    : ($validated['short_description'] ?? null),
                'description_source' => $bggDescription !== null
                    ? 'bgg'
                    : (
                        trim((string) ($validated['short_description'] ?? '')) !== ''
                            ? 'manual'
                            : null
                    ),
                'additional_information' => $validated['additional_information'] ?? null,
                'bgg_url' => $validated['bgg_url'] ?? null,
                'youtube_url' => $validated['youtube_url'] ?? null,
                'is_active' => true,
            ]);

            $this->attachGameToCollections($game, $ownedCollectionIds);

            // Preparar la IA solo para el texto original de BGG.
            if ($bggDescription !== null) {
                GenerateGameDescription::dispatch(
                    $game->id,
                    $bggId,
                    $bggDescription,
                    $userId
                )
                    ->onQueue('descriptions')
                    ->afterCommit();
            }

            foreach ($validated['ideal_player_counts'] ?? [] as $playerCount) {
                $game->idealPlayerCounts()->create([
                    'player_count' => (int) $playerCount,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | CREAR EXPANSIONES IMPORTADAS DE BGG
            |--------------------------------------------------------------------------
            */

            foreach ($selectedBggExpansions as $expansion) {
                $game->expansions()->firstOrCreate(
                    ['name' => $expansion['name']],
                    [
                        'bgg_id' => $expansion['bgg_id'],
                        'bgg_url' => $expansion['bgg_url'] ?? null,
                        'image_url' => $expansion['image_url'] ?? null,
                        'youtube_url' => null,
                        'notes' => null,
                        'is_active' => true,
                    ]
                );
            }

            return $game;
        });

        return redirect()
            ->route('games.index', $returnFilters)
            ->with('success', 'Juego añadido correctamente.');
    }

    private function hasForeignGameReferences(Game $game, int $userId): bool
    {
        // Una ficha global compartida no puede modificarse desde otra cuenta.
        $usedByAnotherUser = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $game->id)
            ->where('gc.created_by', '<>', $userId)
            ->exists();

        // Una expansión puede seguir en otra colección aunque
        // el juego base ya se haya quitado de ella.
        if (! $usedByAnotherUser) {
            $usedByAnotherUser = DB::table('expansions as e')
                ->join('game_collection_expansion as gce', 'gce.expansion_id', '=', 'e.id')
                ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
                ->where('e.game_id', $game->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();
        }

        // Una partida de otra cuenta también conserva esta ficha global.
        if (! $usedByAnotherUser) {
            $usedByAnotherUser = DB::table('plays')
                ->where('game_id', $game->id)
                ->where(function ($query) use ($userId) {
                    $query->where('created_by', '<>', $userId)
                        ->orWhereNull('created_by');
                })
                ->exists();
        }

        // Comprobar igualmente las votaciones históricas ajenas.
        if (! $usedByAnotherUser) {
            $usedByAnotherUser = DB::table('poll_candidates as pc')
                ->join('polls as p', 'p.id', '=', 'pc.poll_id')
                ->where('pc.game_id', $game->id)
                ->where(function ($query) use ($userId) {
                    $query->where('p.created_by', '<>', $userId)
                        ->orWhereNull('p.created_by');
                })
                ->exists();
        }

        return $usedByAnotherUser;
    }

    private function gamePollReturnUrl(Request $request, Game $game): ?string
    {
        $return = $request->query('poll_return');

        if (! is_string($return) ||
            ! preg_match('~^/polls/([1-9][0-9]*)(?:\\?([^#]*))?$~D', $return, $matches)) {
            return null;
        }

        $pollId = (int) $matches[1];

        $poll = Poll::query()
            ->whereKey($pollId)
            ->where('created_by', $request->user()->id)
            ->where(function ($query) use ($game) {
                $query->whereHas('candidates',
                    fn ($candidate) => $candidate->where('game_id', $game->id))
                    ->orWhereHas('plays',
                        fn ($play) => $play->where('game_id', $game->id));
            })
            ->first(['id', 'meetup_id']);

        if ($poll === null) {
            return null;
        }

        parse_str($matches[2] ?? '', $input);
        $params = ['poll' => $poll];

        $origin = $input['from'] ?? null;
        if ($origin === 'history' || ($origin === 'meetup' && $poll->meetup_id !== null)) {
            $params['from'] = $origin;
        }

        $params += PollReturn::query($input['back'] ?? null);

        return route('polls.show', $params);
    }

    private function gameReturnPlayerId(Request $request): ?int
    {
        $playerId = filter_var($request->query('player_return'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($playerId === false) {
            return null;
        }

        return Player::query()->whereKey($playerId)->where('created_by', $request->user()->id)->exists()
            ? $playerId
            : null;
    }

    /** @return array<string, string> */
    private function gameListReturnFilters(Request $request): array
    {
        $filters = [];
        $back = $request->query('back');
        if (is_string($back) && str_starts_with($back, '/games?')) {
            parse_str(substr($back, strlen('/games?')), $query);
            foreach (['collection_id', 'q', 'players', 'mode', 'duration', 'difficulty', 'sort', 'played'] as $key) {
                if (isset($query[$key]) && is_string($query[$key])) {
                    $filters[$key] = $query[$key];
                }
            }
        }

        return $filters;
    }

    /** @param Collection<int, int> $collectionIds */
    private function attachGameToCollections(Game $game, Collection $collectionIds): void
    {
        $rows = $collectionIds
            ->map(fn ($collectionId) => [
                'game_id' => $game->id,
                'game_collection_id' => (int) $collectionId,
            ])
            ->all();

        if (! $rows) {
            return;
        }

        DB::table('game_collection_game')->insertOrIgnore($rows);
    }

    private function userHasGame(int $userId, int $gameId): bool
    {
        return DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $gameId)
            ->where('gc.created_by', $userId)
            ->exists();
    }

    private function authorizeGame(Request $request, Game $game): void
    {
        abort_unless(
            $this->userHasGame((int) $request->user()->id, (int) $game->id),
            403
        );
    }
}
