<?php

namespace App\Http\Controllers;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Player;
use App\Models\Poll;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class PollController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTADO DE VOTACIONES
    |--------------------------------------------------------------------------
    */

    public function index(): Response
    {
        $userId = request()->user()->id;

        $collections = GameCollection::query()
            ->where('created_by', $userId)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);

        $collectionId = request()->integer('collection_id') ?: null;
        if ($collectionId !== null && !$collections->contains('id', $collectionId)) {
            $collectionId = null;
        }
        $status = request()->string('status')->toString();
        if (!in_array($status, ['draft', 'open', 'closed'], true)) {
            $status = '';
        }
        $search = trim(request()->string('search')->toString());

        $polls = Poll::query()
            ->where('created_by', $userId)
            ->withCount([
                'participants',
                'candidates',
                'votes',
                'tieBreakPoll as tie_break_round_count',
            ])
            ->with([
                'gameCollections' => fn ($query) => $query
                    ->where('created_by', $userId),
                'secondGamePoll' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'parent_poll_id', 'status']),
                'firstGamePoll' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'status']),
            ])
            ->when($collectionId, fn ($query, $collectionId) => $query
                ->whereHas('gameCollections', fn ($collectionQuery) => $collectionQuery
                    ->where('game_collections.id', $collectionId)
                    ->where('game_collections.created_by', $userId)))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%' . $search . '%'))
            ->latest()
            ->get();

        // Una sola consulta para las partidas de votaciones propias.
        // Los indicadores públicos solo usan partidas del usuario,
        // pero el borrado protege cualquier partida vinculada.
        $playLinks = DB::table('plays')
            ->join('polls as played_poll', 'played_poll.id', '=', 'plays.poll_id')
            ->where('played_poll.created_by', $userId)
            ->select([
                'plays.poll_id',
                'plays.created_by as play_owner_id',
                'played_poll.parent_poll_id',
            ])
            ->get();

        $playedPollIds = $playLinks
            ->filter(fn ($play) => (int) $play->play_owner_id === (int) $userId)
            ->pluck('poll_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $allPlayedPollIds = $playLinks
            ->pluck('poll_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $originalsWithPlayedSecondIds = $playLinks
            ->pluck('parent_poll_id')
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $polls = $polls->map(function (Poll $poll) use (
            $playedPollIds,
            $allPlayedPollIds,
            $originalsWithPlayedSecondIds
        ) {
            $relatedIds = array_values(array_unique(array_filter([
                (int) $poll->parent_poll_id,
                (int) $poll->tie_break_for_poll_id,
            ])));

            $relatedHasPlay = collect($relatedIds)->contains(
                fn ($id) =>
                    in_array($id, $allPlayedPollIds, true)
                    || in_array($id, $originalsWithPlayedSecondIds, true)
            );

            $deleteBlockReason = match (true) {
                in_array((int) $poll->id, $allPlayedPollIds, true) =>
                    'Tiene partidas registradas. No puede eliminarse.',
                $poll->secondGamePoll !== null =>
                    'Elimina primero la votación del juego 2.',
                (int) $poll->tie_break_round_count > 0 =>
                    'Elimina primero su ronda de desempate.',
                $relatedHasPlay =>
                    'Pertenece a una sesión con partidas registradas.',
                default => null,
            };

            return [
            'id' => $poll->id,
            'name' => $poll->name,
            'token' => $poll->token,
            'status' => $poll->status,
            'session_position' => $poll->parent_poll_id !== null
                ? 2
                : (
                    $poll->secondGamePoll !== null ||
                    ($poll->planned_second_game && $poll->status === 'draft')
                        ? 1
                        : null
                ),
            'linked_poll_id' => $poll->parent_poll_id !== null
                ? (int) $poll->parent_poll_id
                : $poll->secondGamePoll?->id,
            'linked_poll_status' => $poll->parent_poll_id !== null
                ? $poll->firstGamePoll?->status
                : $poll->secondGamePoll?->status,
            'participants_count' => $poll->participants_count,
            'candidates_count' => $poll->candidates_count,
            'tie_break_for_poll_id' => $poll->tie_break_for_poll_id !== null
                ? (int) $poll->tie_break_for_poll_id
                : null,
            'has_registered_play' => in_array(
                (int) ($poll->tie_break_for_poll_id ?? $poll->id),
                $playedPollIds,
                true
            ),
            'created_at' => $poll->created_at?->toIso8601String(),
            'votes_count' => (int) $poll->votes_count,
            'delete_block_reason' => $deleteBlockReason,
            'collections' => $poll->gameCollections
                ->map(fn ($collection) => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                ])
                ->values(),
            ];
        });

        return Inertia::render('polls/index', [
            'polls' => $polls,
            'collections' => $collections,
            'filters' => [
                'collection_id' => $collectionId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function create(): Response
    {
        $userId =
            request()->user()->id;

        $parentPoll = null;
        $parentPollId = request()->integer('parent_poll_id');

        if ($parentPollId > 0) {
            $parentPoll = Poll::query()
                ->whereKey($parentPollId)
                ->where('created_by', $userId)
                ->firstOrFail();

            abort_unless(
                $parentPoll->parent_poll_id === null
                && $parentPoll->tie_break_for_poll_id === null
                && $parentPoll->status === 'draft'
                && $parentPoll->secondGamePoll()->doesntExist(),
                409,
                'Esta sesión no admite una segunda votación nueva.'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | Jugadores
    |--------------------------------------------------------------------------
    */

        $players = Player::query()
            ->where('created_by', $userId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        /*
    |--------------------------------------------------------------------------
    | Colecciones del usuario
    |--------------------------------------------------------------------------
    */

        $collections =
            GameCollection::query()
            ->where(
                'created_by',
                $userId
            )
            ->withCount('games')
            ->orderByDesc(
                'is_default'
            )
            ->orderBy('name')
            ->get();

        /*
    |--------------------------------------------------------------------------
    | Juegos que pertenecen al menos a una colección del usuario
    |--------------------------------------------------------------------------
    */

        $games = Game::query()
            ->where('is_active', true)

            ->whereHas(
                'collections',
                fn ($query) =>
                    $query->where(
                        'game_collections.created_by',
                        $userId
                    )
            )

            ->with([
                /*
             * Necesitamos saber a qué colecciones
             * pertenece cada juego.
             */
                'collections' =>
                fn ($query) =>
                    $query->where(
                        'game_collections.created_by',
                        $userId
                    ),

                'idealPlayerCounts',

                'expansions' =>
                function ($query) {
                    $query
                        ->where(
                            'is_active',
                            true
                        )
                        ->orderBy('name');
                },

                'plays' =>
                function ($query) use (
                    $userId
                ) {
                    $query
                        ->where(
                            'created_by',
                            $userId
                        )
                        ->orderByDesc(
                            'played_at'
                        );
                },
            ])

            ->orderBy('name')
            ->get()

            ->map(
                function (Game $game) {
                    return [
                        'id' =>
                        $game->id,

                        'name' =>
                        $game->name,

                        'image_url' =>
                        $game->image_url,

                        'min_players' =>
                        $game->min_players,

                        'max_players' =>
                        $game->max_players,

                        'min_playtime' =>
                        $game->min_playtime,

                        'max_playtime' =>
                        $game->max_playtime,

                        'complexity' =>
                        $game->complexity,

                        'game_mode' =>
                        $game->game_mode,

                        'game_modes' =>
                        $game->game_modes
                        ?? ($game->game_mode ? [$game->game_mode] : []),

                        /*
                    |--------------------------------------------------------------------------
                    | Colecciones de este juego
                    |--------------------------------------------------------------------------
                    */

                        'collection_ids' =>
                        $game
                            ->collections
                            ->pluck('id')
                            ->values(),

                        'ideal_player_counts' =>
                        $game
                            ->idealPlayerCounts
                            ->pluck(
                                'player_count'
                            )
                            ->values(),

                        /*
                    |--------------------------------------------------------------------------
                    | Expansiones
                    |--------------------------------------------------------------------------
                    */

                        'expansions' =>
                        $game
                            ->expansions
                            ->map(
                                fn($expansion) => [
                                    'id' =>
                                    $expansion->id,

                                    'name' =>
                                    $expansion->name,
                                ]
                            )
                            ->values(),

                        /*
                    |--------------------------------------------------------------------------
                    | Historial
                    |--------------------------------------------------------------------------
                    */

                        'total_plays' =>
                        $game
                            ->plays
                            ->count(),

                        'last_played_at' =>
                        $game
                            ->plays
                            ->first()
                            ?->played_at
                            ?->format(
                                'Y-m-d'
                            ),
                    ];
                }
            )
            ->values();

        $candidateId = request()->integer('game_id');

        return Inertia::render(
            'polls/create',
            [
                'players' =>
                $players,

                'collections' =>
                $collections
                    ->map(
                        fn($collection) => [
                            'id' =>
                            $collection->id,

                            'name' =>
                            $collection->name,

                            'is_default' =>
                            $collection
                                ->is_default,

                            'games_count' =>
                            $collection
                                ->games_count,
                        ]
                    )
                    ->values(),

                'games' =>
                $games,

                'initialCandidateId' => $parentPoll === null && $games->contains('id', $candidateId)
                    ? $candidateId
                    : null,
                'submissionKey' => (string) Str::uuid(),
                'parentPoll' => $parentPoll
                    ? [
                        'id' => $parentPoll->id,
                        'name' => $parentPoll->name,
                        'player_ids' => $parentPoll->participants()
                            ->pluck('player_id')
                            ->filter()
                            ->values(),
                        'collection_ids' => $parentPoll->gameCollections()
                            ->pluck('game_collections.id')
                            ->values(),
                    ]
                    : null,
            ]
        );
    }
    /*
    |--------------------------------------------------------------------------
    | GUARDAR NUEVA VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse {
        $userId =
            (int) $request->user()->id;

        $validated =
            $request->validate([
                'name' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'single_choice' => ['sometimes', 'boolean'],
                'ranking_slots' => ['nullable', 'integer', 'between:1,3'],
                'create_second_game' => ['sometimes', 'boolean'],
                'submission_key' => ['nullable', 'uuid'],
                'parent_poll_id' => [
                    'nullable', 'integer', 'exists:polls,id',
                ],

                'collection_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'collection_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:game_collections,id',
                ],

                'player_ids' => [
                    'required',
                    'array',
                    'min:2',
                ],

                'player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'candidate_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'candidate_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:games,id',
                ],

                'candidate_notes' => [
                    'nullable',
                    'array',
                ],

                'candidate_notes.*' => [
                    'nullable',
                    'string',
                    'max:1000',
                ],

                'candidate_expansion_ids' => [
                    'nullable',
                    'array',
                ],

                'candidate_expansion_ids.*' => [
                    'nullable',
                    'integer',
                    'exists:expansions,id',
                ],
            ]);

        $submissionKey = $validated['submission_key'] ?? null;

        if ($submissionKey !== null) {
            $existing = Poll::query()
                ->where('created_by', $userId)
                ->where('submission_key', $submissionKey)
                ->first();

            if ($existing !== null) {
                return $this->redirectCreatedPoll(
                    $existing,
                    !empty($validated['create_second_game'])
                );
            }
        }

        /*
         * Normalizamos IDs.
         */
        $collectionIds =
            collect(
                $validated[
                    'collection_ids'
                ]
            )
                ->map(
                    fn ($id) =>
                        (int) $id
                )
                ->unique()
                ->values();

        $playerIds =
            collect(
                $validated[
                    'player_ids'
                ]
            )
                ->map(
                    fn ($id) =>
                        (int) $id
                )
                ->unique()
                ->values();

        $candidateIds =
            collect(
                $validated[
                    'candidate_ids'
                ]
            )
                ->map(
                    fn ($id) =>
                        (int) $id
                )
                ->unique()
                ->values();

        /*
         * 1. Las colecciones tienen que ser
         * realmente del usuario.
         */
        $ownedCollectionIds =
            GameCollection::query()
                ->where(
                    'created_by',
                    $userId
                )
                ->whereIn(
                    'id',
                    $collectionIds
                )
                ->pluck('id')
                ->map(
                    fn ($id) =>
                        (int) $id
                );

        if (
            $ownedCollectionIds->count()
            !== $collectionIds->count()
        ) {
            return back()
                ->withErrors([
                    'collection_ids' =>
                        'Alguna de las colecciones seleccionadas no está disponible.',
                ])
                ->withInput();
        }

        /*
         * 2. Los jugadores deben pertenecer al usuario,
         * existir y estar activos.
         */
        $validPlayerIds =
            Player::query()
                ->where('created_by', $userId)
                ->where(
                    'is_active',
                    true
                )
                ->whereIn(
                    'id',
                    $playerIds
                )
                ->pluck('id');

        if (
            $validPlayerIds->count()
            !== $playerIds->count()
        ) {
            return back()
                ->withErrors([
                    'player_ids' =>
                        'Alguno de los jugadores seleccionados no está disponible.',
                ])
                ->withInput();
        }

        /*
         * 3. Cada juego candidato debe:
         *
         * - estar activo
         * - estar dentro de alguna de las
         *   colecciones seleccionadas
         * - pertenecer al contexto del usuario
         */
        $validCandidateIds =
            Game::query()
                ->where(
                    'is_active',
                    true
                )
                ->where('min_players', '<=', $playerIds->count())
                ->where('max_players', '>=', $playerIds->count())
                ->whereIn(
                    'id',
                    $candidateIds
                )
                ->whereHas(
                    'collections',
                    function (
                        $query
                    ) use (
                        $ownedCollectionIds,
                        $userId
                    ) {
                        $query
                            ->where(
                                'game_collections.created_by',
                                $userId
                            )
                            ->whereIn(
                                'game_collections.id',
                                $ownedCollectionIds
                            );
                    }
                )
                ->pluck('id')
                ->map(
                    fn ($id) =>
                        (int) $id
                );

        if (
            $validCandidateIds->count()
            !== $candidateIds->count()
        ) {
            return back()
                ->withErrors([
                    'candidate_ids' =>
                        'Algún juego candidato no está disponible para las colecciones o el número de jugadores seleccionados.',
                ])
                ->withInput();
        }

        /*
         * 4. Validamos juego ↔ expansión.
         *
         * No basta con que la expansión exista:
         * tiene que pertenecer precisamente
         * al juego candidato.
         */
        foreach (
            $candidateIds
            as $gameId
        ) {
            $expansionId =
                $validated[
                    'candidate_expansion_ids'
                ][$gameId]
                ?? null;

            if (!$expansionId) {
                continue;
            }

            $validExpansion =
                Expansion::query()
                    ->whereKey(
                        $expansionId
                    )
                    ->where(
                        'game_id',
                        $gameId
                    )
                    ->where(
                        'is_active',
                        true
                    )
                    ->exists();

            if (!$validExpansion) {
                return back()
                    ->withErrors([
                        "candidate_expansion_ids.$gameId" =>
                            'La expansión seleccionada no pertenece a este juego.',
                    ])
                    ->withInput();
            }
        }

        /*
         * Todo validado.
         * Cada juego es una votación independiente.
         */
        $parentPollId = isset($validated['parent_poll_id'])
            ? (int) $validated['parent_poll_id']
            : null;

        if ($parentPollId !== null && !empty($validated['create_second_game'])) {
            throw ValidationException::withMessages([
                'parent_poll_id' => 'Una sesión admite como máximo dos votaciones.',
            ]);
        }

        $suggestedSlots = Poll::suggestedRankingSlots(
            $playerIds->count(),
            $candidateIds->count()
        );

        // Evitar puntuar todos los juegos cuando hay varios.
        $maximumSlots = max(
            1,
            min(3, $candidateIds->count() - 1)
        );

        $rankingSlots = isset($validated['ranking_slots'])
            ? (int) $validated['ranking_slots']
            : $suggestedSlots;

        if ($rankingSlots > $maximumSlots) {
            throw ValidationException::withMessages([
                'ranking_slots' =>
                    'El número de preferencias es demasiado alto para los juegos candidatos.',
            ]);
        }

        try {
            $poll = DB::transaction(
            function () use (
                $validated,
                $userId,
                $ownedCollectionIds,
                $playerIds,
                $candidateIds,
                $parentPollId,
                $rankingSlots,
                $submissionKey
            ) {
                if ($parentPollId !== null) {
                    $parent = Poll::query()
                        ->lockForUpdate()
                        ->findOrFail($parentPollId);

                    abort_unless(
                        (int) $parent->created_by === $userId,
                        403
                    );

                    if (
                        $parent->parent_poll_id !== null ||
                        $parent->tie_break_for_poll_id !== null ||
                        $parent->status !== 'draft' ||
                        $parent->secondGamePoll()->exists()
                    ) {
                        if ($submissionKey !== null) {
                            $existing = Poll::query()
                                ->where('created_by', $userId)
                                ->where('submission_key', $submissionKey)
                                ->first();

                            if ($existing !== null) {
                                return $existing;
                            }
                        }

                        throw ValidationException::withMessages([
                            'parent_poll_id' =>
                                'La segunda votación ya existe o la primera no está en borrador.',
                        ]);
                    }
                }

                do {
                    $token =
                        Str::upper(
                            Str::random(6)
                        );
                } while (
                    Poll::where(
                        'token',
                        $token
                    )->exists()
                );

                $poll =
                    Poll::create([
                        'created_by' =>
                            $userId,

                        'name' =>
                            $validated[
                                'name'
                            ],

                        'token' =>
                            $token,

                        'status' =>
                            'draft',

                        'single_choice' => $rankingSlots === 1,
                        'ranking_slots' => $rankingSlots,
                        'parent_poll_id' => $parentPollId,
                        'submission_key' => $submissionKey,
                        'planned_second_game' =>
                            $parentPollId === null
                            && !empty($validated['create_second_game']),
                    ]);

                /*
                 * Guardamos las colecciones
                 * usadas en esta sesión.
                 */
                $collectionRows =
                    $ownedCollectionIds
                        ->map(
                            fn (
                                $collectionId
                            ) => [
                                'poll_id' =>
                                    $poll->id,

                                'game_collection_id' =>
                                    $collectionId,
                            ]
                        )
                        ->all();

                DB::table(
                    'poll_game_collection'
                )->insertOrIgnore(
                    $collectionRows
                );

                /*
                 * Participantes.
                 */
                $players =
                    Player::query()
                        ->whereIn(
                            'id',
                            $playerIds
                        )
                        ->get();

                foreach ($players as $player) {
                    $poll
                        ->participants()
                        ->create([
                            'player_id' =>
                                $player->id,

                            'display_name' =>
                                $player->name,
                        ]);
                }

                /*
                 * Candidatos.
                 */
                foreach (
                    $candidateIds
                    as $gameId
                ) {
                    $poll
                        ->candidates()
                        ->create([
                            'game_id' =>
                                $gameId,

                            'expansion_id' =>
                                $validated[
                                    'candidate_expansion_ids'
                                ][$gameId]
                                ?? null,

                            'note' =>
                                $validated[
                                    'candidate_notes'
                                ][$gameId]
                                ?? null,
                        ]);
                }

                return $poll;
            }
        );
        } catch (UniqueConstraintViolationException $e) {
            $existing = $submissionKey === null
                ? null
                : Poll::query()
                    ->where('created_by', $userId)
                    ->where('submission_key', $submissionKey)
                    ->first();

            if ($existing === null) {
                throw $e;
            }

            $poll = $existing;
        }

        return $this->redirectCreatedPoll(
            $poll,
            $parentPollId === null && !empty($validated['create_second_game'])
        );
    }

    private function redirectCreatedPoll(
        Poll $poll,
        bool $prepareSecond
    ): RedirectResponse {
        if (
            $prepareSecond &&
            $poll->parent_poll_id === null &&
            $poll->status === 'draft' &&
            $poll->secondGamePoll()->doesntExist()
        ) {
            return redirect()
                ->route('polls.create', ['parent_poll_id' => $poll->id])
                ->with(
                    'success',
                    'Primer juego preparado. Configura ahora la segunda votación.'
                );
        }

        return redirect()
            ->route(
                'polls.show',
                $poll
            )
            ->with(
                'success',
                'Votación creada correctamente.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | VER VOTACIÓN EN ADMINISTRACIÓN
    |--------------------------------------------------------------------------
    */

    public function show(
        Poll $poll
    ): Response {
        /*
    |--------------------------------------------------------------------------
    | Seguridad
    |--------------------------------------------------------------------------
    */

        abort_unless(
            $poll->created_by ===
                request()->user()->id,
            403
        );

        /*
    |--------------------------------------------------------------------------
    | Cargar datos
    |--------------------------------------------------------------------------
    */

        $poll->load([
            'participants.votes:id,poll_participant_id,position',
            'participants.player:id,color',

            'gameCollections',

            'candidates.game.idealPlayerCounts',

            /*
         * Expansión prevista para el candidato.
         */
            'candidates.expansion',

            'play.game',
            'play.expansion',
            'play.players',

            'plays.game',
            'plays.expansion',
            'plays.players',
        ]);

        /*
    |--------------------------------------------------------------------------
    | Participantes que ya han votado completamente
    |--------------------------------------------------------------------------
    */

        $candidateCount = $poll->candidates->count();
        $requiredVoteCount = $poll->requiredVoteCount($candidateCount);

        $hasCompletedVote = function ($participant) use ($requiredVoteCount): bool {
            if ($requiredVoteCount === 0) {
                return false;
            }

            $positions = $participant->votes
                ->pluck('position')
                ->map(fn ($position) => (int) $position)
                ->unique();

            for ($position = 1; $position <= $requiredVoteCount; $position++) {
                if (!$positions->contains($position)) {
                    return false;
                }
            }

            return true;
        };

        $votedParticipants = $poll->participants
            ->filter($hasCompletedVote)
            ->count();

        /*
    |--------------------------------------------------------------------------
    | Resultados
    |--------------------------------------------------------------------------
    */

        $results = collect();
        $hasClearWinner = false;

        if ($poll->status === 'closed') {
            $poll->load('candidates.votes:id,poll_candidate_id,position');
        }

        if ($poll->status === 'closed' && $poll->candidates->contains(fn ($candidate) => $candidate->votes->isNotEmpty())) {
            $results = $poll->candidates
                ->map(function ($candidate) use ($poll) {
                    $firstVotes = $candidate->votes->where('position', 1)->count();
                    $secondVotes = $candidate->votes->where('position', 2)->count();
                    $thirdVotes = $candidate->votes->where('position', 3)->count();

                    return [
                        'candidate_id' => $candidate->id,
                        'game' => [
                            'id' => $candidate->game->id,
                            'name' => $candidate->game->name,
                            'image_url' => $candidate->game->image_url,
                        ],
                        'first_votes' => $firstVotes,
                        'second_votes' => $secondVotes,
                        'third_votes' => $thirdVotes,
                        'points' => $poll->votePoints(
                            $firstVotes, $secondVotes, $thirdVotes
                        ),
                    ];
                })
                // El nombre estabiliza el orden visual; no decide el ganador.
                ->sort(function (array $a, array $b) {
                    if ($a['points'] !== $b['points']) {
                        return $b['points'] <=> $a['points'];
                    }

                    if ($a['first_votes'] !== $b['first_votes']) {
                        return $b['first_votes'] <=> $a['first_votes'];
                    }

                    if ($a['second_votes'] !== $b['second_votes']) {
                        return $b['second_votes'] <=> $a['second_votes'];
                    }

                    return strcasecmp($a['game']['name'], $b['game']['name']);
                })
                ->values();

            // Ranking de competición: 1, 1, 3 o 1, 2, 2, 4.
            $previousPoints = null;
            $previousFirstVotes = null;
            $previousSecondVotes = null;
            $previousRank = null;

            $results = $results->map(function (array $result, int $index) use (
                &$previousPoints,
                &$previousFirstVotes,
                &$previousSecondVotes,
                &$previousRank
            ) {
                $sameAsPrevious = $index > 0
                    && $result['points'] === $previousPoints
                    && $result['first_votes'] === $previousFirstVotes
                    && $result['second_votes'] === $previousSecondVotes;

                if ($sameAsPrevious) {
                    $rank = $previousRank;
                } else {
                    $rank = $index + 1;
                }

                $previousPoints = $result['points'];
                $previousFirstVotes = $result['first_votes'];
                $previousSecondVotes = $result['second_votes'];
                $previousRank = $rank;

                $result['rank'] = $rank;

                return $result;
            });

            $topCount = $results->where('rank', 1)->count();
            $hasClearWinner = $topCount === 1;

            $results = $results
                ->map(function (array $result) use ($hasClearWinner) {
                    $result['is_winner'] = $hasClearWinner && $result['rank'] === 1;
                    $result['is_top_tie'] = !$hasClearWinner && $result['rank'] === 1;

                    return $result;
                })
                ->values();
        }

        $winnerGameId = $hasClearWinner
            ? ($results->first()['game']['id'] ?? null)
            : null;
        $tieBreakPoll = $poll->tieBreakPoll()->first(['id', 'status']);

        $tieBreakOutcome = $poll->tie_break_for_poll_id === null
            ? \App\Support\PollTieBreakOutcome::forOriginal($poll)
            : null;

        if ($winnerGameId === null && isset($tieBreakOutcome['winner']['game_id'])) {
            $winnerGameId = (int) $tieBreakOutcome['winner']['game_id'];
        }

        $canDrawTieBreak = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
            && $tieBreakOutcome !== null
            && $tieBreakOutcome['status'] === 'closed'
            && $tieBreakOutcome['winner'] === null
            && $tieBreakOutcome['has_counted_votes'];

        $originalPoll = $poll->tie_break_for_poll_id !== null
            ? Poll::query()
                ->where('created_by', $poll->created_by)
                ->find($poll->tie_break_for_poll_id, ['id', 'name'])
            : null;

        $canCreateTieBreak = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
            && $tieBreakPoll === null
            && !$hasClearWinner
            && $results->where('is_top_tie', true)->count() > 1;

        $candidateGameIds = $poll->candidates->pluck('game_id');
        $registeredPlay = $poll->play;

        $linkedPoll = $poll->parent_poll_id !== null
            ? Poll::query()
                ->where('created_by', $poll->created_by)
                ->find($poll->parent_poll_id)
            : Poll::query()
                ->where('created_by', $poll->created_by)
                ->where('parent_poll_id', $poll->id)
                ->first();

        /*
    |--------------------------------------------------------------------------
    | Vista
    |--------------------------------------------------------------------------
    */

        // Ampliar una votación solo antes de recibir el primer voto.
        $canAddCandidates = in_array($poll->status, ['draft', 'open'], true)
            && $poll->tie_break_for_poll_id === null
            && !$poll->votes()->exists();

        $availableGames = collect();
        if ($canAddCandidates) {
            $collectionIds = $poll->gameCollections
                ->where('created_by', request()->user()->id)
                ->pluck('id');

            $participantCount = $poll->participants->count();

            $availableGames = Game::query()
                ->where('is_active', true)
                ->when($participantCount >= 2, fn ($query) => $query
                    ->where('min_players', '<=', $participantCount)
                    ->where('max_players', '>=', $participantCount))
                ->whereNotIn('id', $candidateGameIds)
                ->whereHas('collections', fn ($query) => $query
                    ->where('game_collections.created_by', request()->user()->id)
                    ->whereIn('game_collections.id', $collectionIds))
                ->orderBy('name')
                ->get(['id', 'name', 'image_url']);
        }

        return Inertia::render(
            'polls/show',
            [
                'canAddCandidates' => $canAddCandidates,
                'canChangeVotingMode' => $canAddCandidates,
                'availableGames' => $availableGames,
                'poll' => [
                    'id' =>
                    $poll->id,

                    'name' =>
                    $poll->name,

                    'token' =>
                    $poll->token,

                    'status' =>
                    $poll->status,

                    'is_second_game' => $poll->parent_poll_id !== null,
                    'planned_second_game' => (bool) $poll->planned_second_game,

                    'can_create_tie_break' => $canCreateTieBreak,

                    'tie_break_poll' => $tieBreakPoll ? [
                        'id' => $tieBreakPoll->id,
                        'status' => $tieBreakPoll->status,
                    ] : null,

                    'original_poll' => $originalPoll ? [
                        'id' => $originalPoll->id,
                        'name' => $originalPoll->name,
                    ] : null,

                    'linked_poll' => $linkedPoll
                        ? [
                            'id' => $linkedPoll->id,
                            'name' => $linkedPoll->name,
                            'status' => $linkedPoll->status,
                        ]
                        : null,

                    'can_add_second_game' =>
                        $poll->parent_poll_id === null
                        && $poll->tie_break_for_poll_id === null
                        && $poll->status === 'draft'
                        && $linkedPoll === null,

                    'participants_count' =>
                    $poll
                        ->participants
                        ->count(),

                    'voted_participants_count' =>
                    $votedParticipants,

                    'required_votes' =>
                    $requiredVoteCount,

                    'candidate_count' =>
                    $candidateCount,

                    'single_choice' => (bool) $poll->single_choice,
                    'ranking_slots' => $poll->ranking_slots,

                    'required_vote_count' =>
                    $requiredVoteCount,

                    'has_clear_winner' =>
                    $hasClearWinner,

                    'tie_break_outcome' => $tieBreakOutcome,
                    'can_draw_tie_break' => $canDrawTieBreak,

                    'plays' => $poll->plays->map(fn ($play) => [
                        'id' => $play->id,
                        'played_at' => $play->played_at->format('Y-m-d'),
                        'team_result' => $play->team_result,
                        'game' => [
                            'id' => $play->game->id,
                            'name' => $play->game->name,
                        ],
                        'expansion' => $play->expansion
                            ? [
                                'id' => $play->expansion->id,
                                'name' => $play->expansion->name,
                            ]
                            : null,
                        'players' => $play->players->map(fn ($player) => [
                            'id' => $player->id,
                            'name' => $player->name,
                            'is_winner' => (bool) $player->pivot->is_winner,
                        ])->values(),
                    ])->values(),

                    'registered_play' => $registeredPlay
                        ? [
                            'id' => $registeredPlay->id,
                            'played_at' => $registeredPlay->played_at->format('Y-m-d'),
                            'team_result' => $registeredPlay->team_result,
                            'game' => [
                                'id' => $registeredPlay->game->id,
                                'name' => $registeredPlay->game->name,
                                'image_url' => $registeredPlay->game->image_url,
                            ],
                            'expansion' => $registeredPlay->expansion
                                ? [
                                    'id' => $registeredPlay->expansion->id,
                                    'name' => $registeredPlay->expansion->name,
                                ]
                                : null,
                            'players' => $registeredPlay->players
                                ->map(fn ($player) => [
                                    'id' => $player->id,
                                    'name' => $player->name,
                                    'is_winner' => (bool) $player->pivot->is_winner,
                                ])
                                ->values(),
                            'was_candidate' => $candidateGameIds->contains($registeredPlay->game_id),
                            'was_winner' => $winnerGameId !== null
                                && $winnerGameId === $registeredPlay->game_id,
                        ]
                        : null,

                    'collections' =>
                    $poll
                        ->gameCollections
                        ->map(
                            fn ($collection) => [
                                'id' =>
                                $collection->id,

                                'name' =>
                                $collection->name,
                            ]
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | PARTICIPANTES
                |--------------------------------------------------------------------------
                */

                    'participants' =>
                    $poll
                        ->participants
                        ->map(
                            function (
                                $participant
                            ) use (
                                $hasCompletedVote
                            ) {
                                return [
                                    'id' =>
                                    $participant
                                        ->id,

                                    'display_name' =>
                                    $participant
                                        ->display_name,

                                    'color' => $participant->player?->color,

                                    'vote_token' =>
                                    $participant
                                        ->vote_token,

                                    'has_voted' =>
                                    $hasCompletedVote($participant),
                                ];
                            }
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | CANDIDATOS
                |--------------------------------------------------------------------------
                */

                    'candidates' =>
                    $poll
                        ->candidates
                        ->map(
                            function (
                                $candidate
                            ) {
                                return [
                                    'id' =>
                                    $candidate
                                        ->id,

                                    'note' =>
                                    $candidate
                                        ->note,

                                    /*
                                     * Expansión prevista.
                                     */
                                    'expansion' =>
                                    $candidate
                                        ->expansion
                                        ? [
                                            'id' =>
                                            $candidate
                                                ->expansion
                                                ->id,

                                            'name' =>
                                            $candidate
                                                ->expansion
                                                ->name,
                                        ]
                                        : null,

                                    'game' => [
                                        'id' =>
                                        $candidate
                                            ->game
                                            ->id,

                                        'name' =>
                                        $candidate
                                            ->game
                                            ->name,

                                        'image_url' =>
                                        $candidate
                                            ->game
                                            ->image_url,

                                        'min_players' =>
                                        $candidate
                                            ->game
                                            ->min_players,

                                        'max_players' =>
                                        $candidate
                                            ->game
                                            ->max_players,

                                        'min_playtime' =>
                                        $candidate
                                            ->game
                                            ->min_playtime,

                                        'max_playtime' =>
                                        $candidate
                                            ->game
                                            ->max_playtime,

                                        'complexity' =>
                                        $candidate
                                            ->game
                                            ->complexity,

                                        'game_mode' =>
                                        $candidate
                                            ->game
                                            ->game_mode,

                                        'short_description' =>
                                        $candidate
                                            ->game
                                            ->short_description,

                                        'ideal_player_counts' =>
                                        $candidate
                                            ->game
                                            ->idealPlayerCounts
                                            ->pluck(
                                                'player_count'
                                            )
                                            ->values(),
                                    ],
                                ];
                            }
                        )
                        ->values(),
                ],

                'has_clear_winner' =>
                $hasClearWinner,

                'results' =>
                $results,
            ]
        );
    }

    /**
     * Eliminar una votación propia sin destruir partidas ni otras
     * votaciones accidentalmente.
     *
     * Las votaciones con votos o fuera de borrador necesitan
     * confirmación expresa.
     */
    public function destroy(Request $request, Poll $poll): RedirectResponse
    {
        $userId = (int) $request->user()->id;

        abort_unless((int) $poll->created_by === $userId, 403);

        $blockedReason = DB::transaction(
            function () use ($poll, $request, $userId): ?string {
                $current = Poll::query()
                    ->lockForUpdate()
                    ->findOrFail($poll->id);

                abort_unless(
                    (int) $current->created_by === $userId,
                    403
                );

                if ($current->plays()->exists()) {
                    return 'Esta votación tiene partidas registradas. No se ha eliminado.';
                }

                if ($current->secondGamePoll()->exists()) {
                    return 'Primero debes eliminar el segundo juego de esta sesión.';
                }

                if ($current->tieBreakPoll()->exists()) {
                    return 'Primero debes eliminar la ronda de desempate vinculada.';
                }

                // Comprobar también las partidas del origen de un
                // segundo juego o de una ronda de desempate.
                $relatedPolls = [];

                $relatedIds = array_unique(array_filter([
                    $current->parent_poll_id,
                    $current->tie_break_for_poll_id,
                ]));

                foreach ($relatedIds as $relatedId) {
                    $related = Poll::query()
                        ->lockForUpdate()
                        ->find((int) $relatedId);

                    if ($related === null) {
                        continue;
                    }

                    if ((int) $related->created_by !== $userId) {
                        return 'No puedes modificar una votación vinculada de otra cuenta.';
                    }

                    if (
                        $related->plays()->exists()
                        || $related->secondGamePoll()
                            ->whereHas('plays')
                            ->exists()
                    ) {
                        return 'Esta votación pertenece a una sesión con partidas registradas.';
                    }

                    $relatedPolls[$related->id] = $related;
                }

                $hasVotes = $current->votes()->exists();

                if (
                    ($current->status !== 'draft' || $hasVotes)
                    && $request->input('confirmation') !== 'ELIMINAR'
                ) {
                    return 'Debes escribir ELIMINAR para confirmar el borrado definitivo.';
                }

                // Si se elimina un desempate sin partidas asociadas,
                // no puede quedar un sorteo apuntando a esa ronda.
                if ($current->tie_break_for_poll_id !== null) {
                    $original = $relatedPolls[
                        $current->tie_break_for_poll_id
                    ] ?? null;

                    if ($original !== null) {
                        $original->update([
                            'tie_break_draw_winner_game_id' => null,
                            'tie_break_drawn_at' => null,
                        ]);
                    }
                }

                // Los participantes, candidatos, votos y vínculos
                // con colecciones se eliminan mediante sus FK.
                // Los juegos, jugadores y partidas no se borran.
                $current->delete();

                return null;
            }
        );

        if ($blockedReason !== null) {
            return back()->with('error', $blockedReason);
        }

        $filters = collect($request->query())
            ->only(['search', 'collection_id', 'status'])
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->all();

        return redirect()
            ->route('polls.index', $filters)
            ->with('success', 'Votación eliminada definitivamente.');
    }

    public function updateVotingMode(Request $request, Poll $poll): RedirectResponse
    {
        abort_unless((int) $poll->created_by === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'ranking_slots' => [
                'sometimes', 'required', 'integer', 'between:1,3',
                'prohibits:single_choice',
            ],
            'single_choice' => [
                'sometimes', 'required', 'boolean',
                'prohibits:ranking_slots',
            ],
        ]);

        if (
            !array_key_exists('ranking_slots', $validated)
            && !array_key_exists('single_choice', $validated)
        ) {
            return back()->withErrors([
                'poll' => 'Selecciona el sistema de puntuación.',
            ]);
        }

        return DB::transaction(function () use ($poll, $request, $validated): RedirectResponse {
            $current = Poll::query()->lockForUpdate()->findOrFail($poll->id);

            abort_unless(
                (int) $current->created_by === (int) $request->user()->id,
                403
            );

            // El voto público también bloquea la fila de la votación.
            // Así no cambiamos las reglas mientras alguien está votando.
            if (
                !in_array($current->status, ['draft', 'open'], true)
                || $current->tie_break_for_poll_id !== null
                || $current->votes()->exists()
            ) {
                return back()->withErrors([
                    'poll' => 'Solo puedes cambiar la puntuación antes de recibir el primer voto.',
                ]);
            }

            if (array_key_exists('ranking_slots', $validated)) {
                $requested = (int) $validated['ranking_slots'];
                $candidateCount = $current->candidates()->count();
                $maximum = max(1, min(3, $candidateCount - 1));

                if ($candidateCount === 0 || $requested > $maximum) {
                    return back()->withErrors([
                        'poll' => 'El número de preferencias supera el permitido para los juegos candidatos.',
                    ]);
                }

                $current->update([
                    'ranking_slots' => $requested,
                    'single_choice' => $requested === 1,
                ]);
            } else {
                // Mantener la compatibilidad con peticiones antiguas.
                if ($current->ranking_slots !== null) {
                    return back()->withErrors([
                        'poll' => 'Esta votación utiliza el selector de preferencias.',
                    ]);
                }

                $current->update([
                    'single_choice' => (bool) $validated['single_choice'],
                ]);
            }

            return redirect()
                ->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Sistema de puntuación actualizado.');
        });
    }

    /*
    |--------------------------------------------------------------------------
    | AÑADIR JUEGO CANDIDATO A UNA VOTACIÓN EXISTENTE
    |--------------------------------------------------------------------------
    */

    public function addCandidate(Request $request, Poll $poll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless((int) $poll->created_by === $userId, 403);

        // Mismo bloqueo que utiliza el guardado de votos.
        return DB::transaction(function () use ($poll, $request, $userId): RedirectResponse {
            $current = Poll::query()
                ->whereKey($poll->id)
                ->where('created_by', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->tie_break_for_poll_id !== null) {
                return back()->withErrors([
                    'game_id' => 'No puedes añadir juegos a una ronda de desempate.',
                ]);
            }

            if (! in_array($current->status, ['draft', 'open'], true)) {
                return back()->withErrors([
                    'game_id' => 'No puedes añadir candidatos a una votación cerrada.',
                ]);
            }

            if ($current->votes()->exists()) {
                return back()->withErrors([
                    'game_id' => 'Ya se han recibido votos. No puedes añadir candidatos.',
                ]);
            }

            $validated = $request->validate([
                'game_id' => ['required', 'integer', Rule::exists('games', 'id')],
            ]);

            $ownedCollectionIds = $current->gameCollections()
                ->where('game_collections.created_by', $userId)
                ->pluck('game_collections.id');

            $game = Game::query()
                ->whereKey((int) $validated['game_id'])
                ->where('is_active', true)
                ->whereHas('collections', fn ($query) => $query
                    ->where('game_collections.created_by', $userId)
                    ->whereIn('game_collections.id', $ownedCollectionIds))
                ->first();

            if (!$game) {
                return back()->withErrors([
                    'game_id' => 'El juego no pertenece a las colecciones de esta votación.',
                ]);
            }

            // Si ya hay participantes suficientes, el juego
            // debe admitir el número actual de jugadores.
            $participantCount = $current->participants()->count();

            if (
                $participantCount >= 2 &&
                (
                    $participantCount < (int) $game->min_players ||
                    $participantCount > (int) $game->max_players
                )
            ) {
                return back()->withErrors([
                    'game_id' => 'Este juego no admite el número de jugadores de la votación.',
                ]);
            }

            if ($current->candidates()->where('game_id', $game->id)->exists()) {
                return back()->withErrors([
                    'game_id' => 'Este juego ya está incluido en la votación.',
                ]);
            }

            $current->candidates()->create(['game_id' => $game->id]);

            return redirect()
                ->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Juego añadido a la votación.');
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ABRIR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function open(
        Poll $poll
    ): RedirectResponse {
        /*
         * Solo el propietario.
         */
        abort_unless(
            $poll->created_by ===
                request()->user()->id,
            403
        );

        /*
         * Solo podemos abrir un borrador.
         */
        if (
            $poll->status !== 'draft'
        ) {
            return back();
        }

        /*
         * Necesitamos un mínimo de
         * 2 participantes y 1 juego.
         */
        if (
            $poll
            ->participants()
            ->count() < 2
            ||
            $poll
            ->candidates()
            ->count() < 1
        ) {
            return back()
                ->withErrors([
                    'poll' =>
                    'La votación necesita al menos 2 participantes y 1 juego.',
                ]);
        }

        $opened = Poll::query()
            ->whereKey($poll->id)
            ->where('status', 'draft')
            ->update(['status' => 'open']);

        if ($opened === 0) {
            return back();
        }

        return redirect()
            ->route(
                'polls.show',
                $this->pollReturnParameters($poll)
            )
            ->with(
                'success',
                'Votación abierta correctamente.'
            );
    }


    public function recommendations(
        Request $request
    ): JsonResponse {
        $validated =
            $request->validate([
                'player_ids' => [
                    'required',
                    'array',
                    'min:2',
                ],

                'player_ids.*' => [
                    'integer',
                    'distinct',

                    Rule::exists(
                        'players',
                        'id'
                    )->where(
                        fn($query) =>
                        $query->where(
                            'is_active',
                            true
                        )
                            ->where('created_by', $request->user()->id)
                    ),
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
            ]);

        $userId =
            $request->user()->id;

        /*
    |--------------------------------------------------------------------------
    | COLECCIONES VÁLIDAS
    |--------------------------------------------------------------------------
    */

        $collectionIds =
            GameCollection::query()
            ->where(
                'created_by',
                $userId
            )
            ->whereIn(
                'id',
                $validated['collection_ids']
            )
            ->pluck('id');

        if (
            $collectionIds->count()
            !==
            count(
                $validated['collection_ids']
            )
        ) {
            throw ValidationException::withMessages([
                'collection_ids' =>
                'Una de las colecciones seleccionadas no es válida.',
            ]);
        }

        $playerIds =
            collect(
                $validated['player_ids']
            )
            ->map(
                fn($id) =>
                (int) $id
            )
            ->values();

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
            ->with([
                'plays' =>
                function ($query) use (
                    $userId
                ) {
                    $query
                        ->where(
                            'created_by',
                            $userId
                        )
                        ->with([
                            'players:id,name',
                        ])
                        ->orderByDesc(
                            'played_at'
                        )
                        ->orderByDesc('id');
                },
            ])
            ->get();

        /*
    |--------------------------------------------------------------------------
    | ANALIZAR HISTORIAL DEL GRUPO
    |--------------------------------------------------------------------------
    */

        $recommendations =
            $games
            ->map(
                function (
                    Game $game
                ) use (
                    $playerIds
                ) {
                    $plays =
                        $game->plays;

                    /*
                     * Partidas en las que estaban
                     * TODOS los jugadores elegidos.
                     *
                     * Puede haber además otras
                     * personas en esa partida.
                     */
                    $groupPlays =
                        $plays
                        ->filter(
                            function (
                                $play
                            ) use (
                                $playerIds
                            ) {
                                $playPlayerIds =
                                    $play
                                    ->players
                                    ->pluck(
                                        'id'
                                    );

                                return
                                    $playerIds
                                    ->diff(
                                        $playPlayerIds
                                    )
                                    ->isEmpty();
                            }
                        )
                        ->values();

                    /*
                     * Qué jugadores seleccionados
                     * han jugado alguna vez a este
                     * juego.
                     */
                    $familiarPlayerIds =
                        $plays
                        ->flatMap(
                            fn($play) =>
                            $play
                                ->players
                                ->pluck(
                                    'id'
                                )
                        )
                        ->intersect(
                            $playerIds
                        )
                        ->unique()
                        ->values();

                    /*
                     * Partidas en las que estaba
                     * al menos uno de los jugadores.
                     */
                    $playsWithAnySelected =
                        $plays
                        ->filter(
                            function (
                                $play
                            ) use (
                                $playerIds
                            ) {
                                return
                                    $play
                                    ->players
                                    ->pluck(
                                        'id'
                                    )
                                    ->intersect(
                                        $playerIds
                                    )
                                    ->isNotEmpty();
                            }
                        )
                        ->values();

                    return [
                        'game_id' =>
                        $game->id,

                        'name' =>
                        $game->name,

                        /*
                         * Veces que ESTE grupo
                         * completo lo ha jugado.
                         */
                        'group_plays' =>
                        $groupPlays
                            ->count(),

                        /*
                         * Cuántos de los jugadores
                         * seleccionados conocen ya
                         * el juego según el historial.
                         */
                        'familiar_players' =>
                        $familiarPlayerIds
                            ->count(),

                        'selected_players' =>
                        $playerIds
                            ->count(),

                        /*
                         * Partidas totales del juego
                         * registradas por el usuario.
                         */
                        'total_plays' =>
                        $plays->count(),

                        'last_group_played_at' =>
                        $groupPlays
                            ->first()
                            ?->played_at
                            ?->format(
                                'Y-m-d'
                            ),

                        'last_selected_played_at' =>
                        $playsWithAnySelected
                            ->first()
                            ?->played_at
                            ?->format(
                                'Y-m-d'
                            ),
                    ];
                }
            );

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

                    if (
                        $aDate !== null &&
                        $bDate !== null &&
                        $aDate !== $bDate
                    ) {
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

                        'rank' =>
                        $index + 1,
                    ];
                }
            );

        return response()->json([
            'recommendations' =>
            $recommendations,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CERRAR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function close(Poll $poll): RedirectResponse
    {
        abort_unless(
            (int) $poll->created_by === (int) request()->user()->id,
            403
        );

        // Compartimos el bloqueo con el guardado de votos:
        // un voto y un cierre no pueden completarse a la vez.
        return DB::transaction(function () use ($poll): RedirectResponse {
            $current = Poll::query()
                ->lockForUpdate()
                ->findOrFail($poll->id);

            abort_unless(
                (int) $current->created_by === (int) request()->user()->id,
                403
            );

            if ($current->status !== 'open') {
                return back();
            }

            $current->load([
                'participants.votes',
                'candidates',
            ]);

            $required = $current->requiredVoteCount(
                $current->candidates->count()
            );

            if ($required === 0) {
                return back()->withErrors([
                    'poll' => 'La votación no tiene juegos candidatos.',
                ]);
            }

            $completed = $current->participants
                ->filter(function ($participant) use ($required): bool {
                    $positions = $participant->votes
                        ->pluck('position')
                        ->map(fn ($position) => (int) $position)
                        ->unique();

                    for ($position = 1; $position <= $required; $position++) {
                        if (! $positions->contains($position)) {
                            return false;
                        }
                    }

                    return true;
                })
                ->count();

            if ($completed === 0) {
                return back()->withErrors([
                    'poll' =>
                        'Todavía no ha completado su voto ningún participante.',
                ]);
            }

            $current->update(['status' => 'closed']);

            return redirect()
                ->route(
                    'polls.show',
                    $this->pollReturnParameters($current)
                )
                ->with(
                    'success',
                    'Votación cerrada. Ya puedes ver los resultados.'
                );
        });
    }

    private function pollReturnParameters(Poll $poll): array
    {
        $back = request()->query('back');

        return is_string($back) && str_starts_with($back, '/polls?')
            ? ['poll' => $poll, 'back' => $back]
            : ['poll' => $poll];
    }
}
