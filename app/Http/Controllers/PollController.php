<?php

namespace App\Http\Controllers;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\DeadlineLabel;
use App\Support\FriendInvitations;
use App\Support\MeetupGameSuggestions;
use App\Support\MeetupPollAttendance;
use App\Support\PollDecision;
use App\Support\PollReturn;
use App\Support\PollTieBreakOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PollController extends Controller
{
    private const DEADLINE_TIMEZONE = 'Europe/Madrid';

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
        if ($collectionId !== null && ! $collections->contains('id', $collectionId)) {
            $collectionId = null;
        }
        $status = request()->string('status')->toString();
        if (! in_array($status, ['draft', 'open', 'closed'], true)) {
            $status = '';
        }
        $search = trim(request()->string('search')->toString());

        $polls = Poll::query()
            ->select([
                'id',
                'name',
                'token',
                'status',
                'created_by',
                'meetup_id',
                'meetup_slot',
                'parent_poll_id',
                'planned_second_game',
                'tie_break_for_poll_id',
                'created_at',
            ])
            ->where('created_by', $userId)
            ->withCount([
                'participants',
                'candidates',
                'votes',
                'tieBreakPoll as tie_break_round_count',
            ])
            ->with([
                'meetup:id,created_by,name,has_second_game,starts_on,timezone,status',
                'meetup.polls' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'meetup_id', 'meetup_slot', 'status']),
                'gameCollections' => fn ($query) => $query
                    ->where('game_collections.created_by', $userId)
                    ->select([
                        'game_collections.id',
                        'game_collections.name',
                    ]),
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
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->latest()
            // Juego 1 y juego 2 se crean en el mismo segundo: sin desempate
            // el orden cambia entre recargas según la base de datos.
            ->orderByDesc('id')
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
                'played_poll.tie_break_for_poll_id',
            ])
            ->distinct()
            ->get();

        $playedPollIds = $playLinks
            ->filter(fn ($play) => (int) $play->play_owner_id === (int) $userId)
            ->mapWithKeys(fn ($play) => [(int) ($play->tie_break_for_poll_id ?? $play->poll_id) => true])
            ->all();

        $allPlayedPollIds = $playLinks
            ->pluck('poll_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        $originalsWithPlayedSecondIds = $playLinks
            ->pluck('parent_poll_id')
            ->filter(fn ($id) => $id !== null)
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        // La lista agrupa por quedada; un desempate va con la de su original.
        $pollMeetups = $polls->mapWithKeys(fn (Poll $poll) => [
            $poll->id => $poll->meetup !== null
                ? ['id' => $poll->meetup->id, 'name' => $poll->meetup->name]
                : null,
        ]);

        $polls = $polls->map(function (Poll $poll) use (
            $playedPollIds,
            $allPlayedPollIds,
            $originalsWithPlayedSecondIds,
            $pollMeetups
        ) {
            $relatedIds = array_values(array_unique(array_filter([
                (int) $poll->parent_poll_id,
                (int) $poll->tie_break_for_poll_id,
            ])));

            $relatedHasPlay = collect($relatedIds)->contains(
                fn ($id) => isset($allPlayedPollIds[$id])
                    || isset($originalsWithPlayedSecondIds[$id])
            );

            $deleteBlockReason = match (true) {
                isset($allPlayedPollIds[(int) $poll->id]) => 'Tiene partidas registradas. No puede eliminarse.',
                $poll->secondGamePoll !== null => 'Elimina primero la votación del juego 2.',
                (int) $poll->getAttribute('tie_break_round_count') > 0 => 'Elimina primero su ronda de desempate.',
                $relatedHasPlay => 'Pertenece a una sesión con partidas registradas.',
                default => null,
            };

            $canPrepareSecondGame = $poll->meetup_id === null
                && $poll->parent_poll_id === null
                && $poll->secondGamePoll === null
                && $poll->planned_second_game
                && $poll->status === 'draft';

            $meetupPosition = $poll->meetupSessionPosition();
            $linkedPoll = $poll->parent_poll_id !== null
                ? $poll->firstGamePoll
                : $poll->secondGamePoll;
            if ($linkedPoll === null && $meetupPosition !== null) {
                $linkedPoll = $poll->meetup?->polls->firstWhere('meetup_slot', 3 - $meetupPosition);
            }

            return [
                'id' => $poll->id,
                'name' => $poll->name,
                'token' => $poll->token,
                'status' => $poll->status,
                'session_position' => $meetupPosition ?? match (true) {
                    $poll->parent_poll_id !== null => 2,
                    $poll->secondGamePoll !== null, $canPrepareSecondGame => 1,
                    default => null,
                },
                'can_prepare_second_game' => $canPrepareSecondGame,
                'prepare_second_meetup_game_url' => $this->prepareSecondMeetupGameUrl($poll, $meetupPosition, $linkedPoll),
                'linked_poll_id' => $linkedPoll?->id,
                'linked_poll_status' => $linkedPoll?->status,
                'participants_count' => $poll->participants_count,
                'candidates_count' => $poll->candidates_count,
                'tie_break_for_poll_id' => $poll->tie_break_for_poll_id !== null
                    ? (int) $poll->tie_break_for_poll_id
                    : null,
                'has_registered_play' => isset(
                    $playedPollIds[(int) ($poll->tie_break_for_poll_id ?? $poll->id)]
                ),
                'created_at' => $poll->created_at?->toIso8601String(),
                // La fecha que importa es la de la quedada, no cuándo se creó.
                'meetup_date' => $poll->meetup?->starts_on?->toDateString(),
                'meetup' => $pollMeetups[$poll->id]
                    ?? ($poll->tie_break_for_poll_id !== null
                        ? ($pollMeetups[(int) $poll->tie_break_for_poll_id] ?? null)
                        : null),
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
            // Votaciones abiertas en quedadas de otros a las que le han invitado.
            'invitedVotes' => array_values(array_filter(
                FriendInvitations::forUser(request()->user()),
                fn (array $meetup) => $meetup['view'] === 'poll',
            )),
            // Amigo que no organiza: ni votaciones ni jugadores propios. Solo
            // ve sus votaciones abiertas, sin las herramientas del organizador.
            'guestOnly' => ! Poll::query()->where('created_by', request()->user()->id)->exists()
                && ! Player::query()->where('created_by', request()->user()->id)->exists(),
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

    public function create(): Response|RedirectResponse
    {
        $userId =
            request()->user()->id;

        $parentPoll = null;
        $parentPollId = request()->integer('parent_poll_id');

        $meetupSource = null;
        $meetup = null;

        $sourceInput = request()->validate([
            'meetup_id' => [
                'nullable', 'required_with:meetup_slot',
                'integer', 'min:1',
            ],
            'meetup_slot' => [
                'nullable', 'required_with:meetup_id',
                'integer', 'in:1,2',
            ],
        ]);

        if (! empty($sourceInput['meetup_id'])) {
            $meetup = Meetup::query()
                ->whereKey($sourceInput['meetup_id'])
                ->where('created_by', $userId)
                ->firstOrFail();

            $slot = (int) $sourceInput['meetup_slot'];

            $existingPoll = $this->meetupPoll($meetup, $slot)->first(['id', 'status']);

            if ($existingPoll !== null) {
                if ($existingPoll->status === 'draft' && request()->query('propuestas') === '1') {
                    return redirect()->route('polls.show', [
                        'poll' => $existingPoll, 'from' => 'meetup', 'propuestas' => '1',
                    ])->withFragment('candidatos');
                }

                return redirect()->route('polls.show', $existingPoll);
            }

            $preparationError = $this->meetupPollPreparationError($meetup, $slot);
            if ($preparationError !== null) {
                return redirect()->route('meetups.show', $meetup)
                    ->withFragment('preparar-juegos')
                    ->with('error', $preparationError);
            }

            $parentPollId = $this->meetupPollParent(
                $meetup,
                $slot
            )->id ?? 0;

            $activity = $slot === 1 ? 'first_game' : 'second_game';

            $confirmedIds = $meetup->invitations()
                ->where($activity, 'yes')
                ->whereNotNull('responded_at')
                ->whereNotNull('player_id')
                ->pluck('player_id')
                ->all();

            $meetupSource = [
                'id' => $meetup->id,
                'slot' => $slot,
                'name' => $meetup->name,
                'game_suggestions' => MeetupGameSuggestions::forOrganizer($meetup, $slot),
                'poll_name' => Str::limit($meetup->name, 220, '')
                    .' · Juego '.$slot,
                'player_ids' => Player::query()
                    ->where('created_by', $userId)
                    ->where('is_active', true)
                    ->whereIn('id', $confirmedIds)
                    ->orderBy('id')
                    ->pluck('id')
                    ->all(),
            ];
        }

        if ($parentPollId > 0) {
            $parentPoll = Poll::query()
                ->whereKey($parentPollId)
                ->where('created_by', $userId)
                ->firstOrFail();

            abort_if(
                $parentPoll->meetup_id !== null
                    && $meetupSource === null,
                403,
                'Prepara el segundo juego desde la partida.'
            );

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
                fn ($query) => $query->where(
                    'game_collections.created_by',
                    $userId
                )
            )

            ->with([
                /*
             * Necesitamos saber a qué colecciones
             * pertenece cada juego.
             */
                'collections' => fn ($query) => $query->where(
                    'game_collections.created_by',
                    $userId
                ),

                'idealPlayerCounts',

                'expansions' => function ($query) {
                    $query
                        ->where(
                            'is_active',
                            true
                        )
                        ->orderBy('name');
                },
            ])
            ->withCount(['plays as total_plays' => fn ($query) => $query
                ->where('created_by', $userId)])
            ->withMax(['plays as last_played_at' => fn ($query) => $query
                ->where('created_by', $userId)], 'played_at')

            ->orderBy('name')
            ->get()

            ->map(
                function (Game $game) {
                    $lastPlayedAt = $game->getAttribute('last_played_at');

                    return [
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

                        /*
                    |--------------------------------------------------------------------------
                    | Colecciones de este juego
                    |--------------------------------------------------------------------------
                    */

                        'collection_ids' => $game
                            ->collections
                            ->pluck('id')
                            ->values(),

                        'ideal_player_counts' => $game->catalogPlayerRange()['ideal_player_counts'],

                        /*
                    |--------------------------------------------------------------------------
                    | Expansiones
                    |--------------------------------------------------------------------------
                    */

                        'expansions' => $game
                            ->expansions
                            ->map(
                                fn ($expansion) => [
                                    'id' => $expansion->id,

                                    'name' => $expansion->name,
                                ]
                            )
                            ->values(),

                        /*
                    |--------------------------------------------------------------------------
                    | Historial
                    |--------------------------------------------------------------------------
                    */

                        'total_plays' => (int) $game->getAttribute('total_plays'),

                        'last_played_at' => $lastPlayedAt
                            ? substr((string) $lastPlayedAt, 0, 10)
                            : null,
                    ];
                }
            )
            ->values();

        $candidateId = request()->integer('game_id');
        $collectionId = request()->integer('collection_id');

        return Inertia::render(
            'polls/create',
            [
                'players' => $players,

                'collections' => $collections
                    ->map(
                        fn ($collection) => [
                            'id' => $collection->id,

                            'name' => $collection->name,

                            'is_default' => $collection
                                ->is_default,

                            'games_count' => $collection
                                ->games_count,
                        ]
                    )
                    ->values(),

                'games' => $games,

                'initialCandidateId' => $parentPoll === null && $games->contains('id', $candidateId)
                    ? $candidateId
                    : null,
                'initialCollectionId' => $parentPoll === null && $meetupSource === null
                    && $collections->contains('id', $collectionId)
                        ? $collectionId
                        : null,
                'submissionKey' => (string) Str::uuid(),
                'meetupSource' => $meetupSource,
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
                'meetup_id' => [
                    'nullable', 'required_with:meetup_slot',
                    'integer', 'min:1',
                ],
                'meetup_slot' => [
                    'nullable', 'required_with:meetup_id',
                    'integer', 'in:1,2',
                ],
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
                    ! empty($validated['create_second_game'])
                );
            }
        }

        /*
         * Normalizamos IDs.
         */
        $collectionIds =
            collect(
                (array) $validated[
                    'collection_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $playerIds =
            collect(
                (array) $validated[
                    'player_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $candidateIds =
            collect(
                (array) $validated[
                    'candidate_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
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
                    fn ($id) => (int) $id
                );

        if (
            $ownedCollectionIds->count()
            !== $collectionIds->count()
        ) {
            return back()
                ->withErrors([
                    'collection_ids' => 'Alguna de las colecciones seleccionadas no está disponible.',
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
                    'player_ids' => 'Alguno de los jugadores seleccionados no está disponible.',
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
                    fn ($id) => (int) $id
                );

        if (
            $validCandidateIds->count()
            !== $candidateIds->count()
        ) {
            return back()
                ->withErrors([
                    'candidate_ids' => 'Algún juego candidato no está disponible para las colecciones o el número de jugadores seleccionados.',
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
            $candidateIds as $gameId
        ) {
            $expansionId =
                $validated[
                    'candidate_expansion_ids'
                ][$gameId]
                ?? null;

            if (! $expansionId) {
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

            if (! $validExpansion) {
                return back()
                    ->withErrors([
                        "candidate_expansion_ids.$gameId" => 'La expansión seleccionada no pertenece a este juego.',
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

        if ($parentPollId !== null && ! empty($validated['create_second_game'])) {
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
                'ranking_slots' => 'El número de preferencias es demasiado alto para los juegos candidatos.',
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
                    $meetup = null;
                    $meetupSlot = null;

                    if (! empty($validated['meetup_id'])) {
                        $meetup = Meetup::query()
                            ->whereKey($validated['meetup_id'])
                            ->where('created_by', $userId)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $meetupSlot = (int) $validated['meetup_slot'];

                        $existing = $this->meetupPoll(
                            $meetup,
                            $meetupSlot
                        )->first();

                        if ($existing) {
                            if (
                                $submissionKey !== null
                                && $existing->submission_key === $submissionKey
                            ) {
                                return $existing;
                            }

                            Inertia::flash('toast', [
                                'type' => 'info',
                                'message' => 'Esta partida ya tenía una votación. Se ha conservado la que estaba guardada.',
                            ]);

                            return redirect()->route('polls.show', $existing);
                        }

                        $preparationError = $this->meetupPollPreparationError($meetup, $meetupSlot);
                        if ($preparationError !== null) {
                            return redirect()->route('meetups.show', $meetup)
                                ->withFragment('preparar-juegos')
                                ->with('error', $preparationError);
                        }

                        if (! empty($validated['create_second_game'])) {
                            throw ValidationException::withMessages([
                                'meetup_id' => 'Prepara cada votación desde su quedada.',
                            ]);
                        }

                        $expectedParentId = $this->meetupPollParent(
                            $meetup,
                            $meetupSlot
                        )?->id;

                        if ($parentPollId !== $expectedParentId) {
                            throw ValidationException::withMessages([
                                'meetup_id' => 'La primera votación ha cambiado. Vuelve a abrir la preparación desde la partida.',
                            ]);
                        }
                    }

                    if ($parentPollId !== null) {
                        $parent = Poll::query()
                            ->lockForUpdate()
                            ->findOrFail($parentPollId);

                        abort_unless(
                            (int) $parent->created_by === $userId,
                            403
                        );

                        if (
                            $parent->meetup_id !== null
                            && (
                                $meetup === null
                                || $parent->meetup_id !== $meetup->id
                                || $meetupSlot !== 2
                            )
                        ) {
                            throw ValidationException::withMessages([
                                'parent_poll_id' => 'Prepara el segundo juego desde la partida.',
                            ]);
                        }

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
                                'parent_poll_id' => 'La segunda votación ya existe o la primera no está en borrador.',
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
                            'created_by' => $userId,

                            'name' => $validated[
                                    'name'
                                ],

                            'token' => $token,

                            'status' => 'draft',

                            'single_choice' => $rankingSlots === 1,
                            'ranking_slots' => $rankingSlots,
                            'parent_poll_id' => $parentPollId,
                            'submission_key' => $submissionKey,
                            'meetup_id' => $meetup?->id,
                            'meetup_slot' => $meetupSlot,
                            'planned_second_game' => $parentPollId === null
                                && ! empty($validated['create_second_game']),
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
                                    'poll_id' => $poll->id,

                                    'game_collection_id' => $collectionId,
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
                                'player_id' => $player->id,

                                'display_name' => $player->name,
                            ]);
                    }

                    /*
                     * Candidatos.
                     */
                    foreach (
                        $candidateIds as $gameId
                    ) {
                        $poll
                            ->candidates()
                            ->create([
                                'game_id' => $gameId,

                                'expansion_id' => $validated[
                                        'candidate_expansion_ids'
                                    ][$gameId]
                                    ?? null,

                                'note' => $validated[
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

        if ($poll instanceof RedirectResponse) {
            return $poll;
        }

        return $this->redirectCreatedPoll(
            $poll,
            $parentPollId === null && ! empty($validated['create_second_game'])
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
                ->route('polls.create', ['parent_poll_id' => $poll->id, ...PollReturn::query(request()->query('back'))])
                ->with(
                    'success',
                    'Primer juego preparado. Configura ahora la segunda votación.'
                );
        }

        return redirect()
            ->route(
                'polls.show',
                $this->pollReturnParameters($poll)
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
            'participants.player:id,color',

            'gameCollections',

            'candidates.game.idealPlayerCounts',

            /*
         * Expansión prevista para el candidato.
         */
            'candidates.expansion',
        ]);

        $meetupAttendance = null;
        $addableGuests = [];

        if ($poll->meetup_id !== null && in_array($poll->status, ['draft', 'open'], true)) {
            $availableInvitations = MeetupInvitation::query()
                ->where('meetup_id', $poll->meetup_id)
                ->whereHas('meetup', fn ($query) => $query->where('created_by', $poll->created_by))
                ->whereHas('player', fn ($query) => $query
                    ->where('created_by', $poll->created_by)
                    ->where('is_active', true))
                ->with('meetup:id,status')
                ->orderBy('display_name')
                ->get(['id', 'meetup_id', 'player_id', 'display_name', 'first_game', 'second_game', 'responded_at']);

            $meetupAttendance = MeetupPollAttendance::differences($poll, $availableInvitations);
            if ($poll->status === 'draft' && $poll->tie_break_for_poll_id === null
                && $availableInvitations->first()?->meetup?->status !== 'cancelled') {
                $addableGuests = $meetupAttendance['missing_invitations']
                    ->map(fn (MeetupInvitation $guest) => $guest->only(['id', 'display_name']))
                    ->values()->all();
            }
            unset($meetupAttendance['missing_invitations']);
        }

        /*
    |--------------------------------------------------------------------------
    | Participantes que ya han votado completamente
    |--------------------------------------------------------------------------
    */

        $candidateCount = $poll->candidates->count();
        $requiredVoteCount = $poll->requiredVoteCount($candidateCount);

        $completedParticipants = $poll->participants()
            ->withCompletedVote($requiredVoteCount)
            ->pluck('id')
            ->flip();
        $votedParticipants = $completedParticipants->count();

        /*
    |--------------------------------------------------------------------------
    | Resultados
    |--------------------------------------------------------------------------
    */

        $voteCounts = $poll->status === 'closed'
            ? PollDecision::voteCounts($poll->candidates->modelKeys())
            : collect();
        $results = PollDecision::classification($poll, $voteCounts);
        $hasClearWinner = $results->first()['is_winner'] ?? false;

        $winnerGameId = $hasClearWinner
            ? ($results->first()['game']['id'] ?? null)
            : null;
        $tieBreakOutcome = $poll->tie_break_for_poll_id === null
            ? PollTieBreakOutcome::forOriginal($poll)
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
                ->find($poll->tie_break_for_poll_id, ['id', 'name', 'created_by'])
            : null;

        $canCreateTieBreak = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
            && $tieBreakOutcome === null
            && ! $hasClearWinner
            && $results->where('is_top_tie', true)->count() > 1;

        $candidateGameIds = $poll->candidates->pluck('game_id');
        $roundIds = match (true) {
            $originalPoll !== null => [$poll->id],
            $tieBreakOutcome !== null => [$tieBreakOutcome['poll_id']],
            default => [],
        };

        $registeredPlays = Play::forPollRegistration($originalPoll ?? $poll, $roundIds)
            ->with(['game', 'expansion', 'players'])
            ->orderBy('id')
            ->get();
        $registeredPlay = $registeredPlays->first();

        $linkedPoll = $poll->parent_poll_id !== null
            ? Poll::query()
                ->where('created_by', $poll->created_by)
                ->find($poll->parent_poll_id)
            : Poll::query()
                ->where('created_by', $poll->created_by)
                ->where('parent_poll_id', $poll->id)
                ->first();

        $meetupPosition = $poll->meetupSessionPosition();
        if ($linkedPoll === null && $meetupPosition !== null) {
            $linkedPoll = $poll->otherMeetupPollQuery($meetupPosition)->first(['id', 'name', 'status']);
        }

        // Rehacer: borrar esta votación de la quedada y volver a prepararla.
        $canRedo = $poll->meetup_id !== null && $poll->tie_break_for_poll_id === null;
        $redoBlockReason = ! $canRedo ? null : match (true) {
            $poll->plays()->exists() => 'Ya tiene una partida registrada, así que se conserva.',
            $poll->secondGamePoll()->exists() => 'Rehaz primero la votación del juego 2.',
            $poll->tieBreakPoll()->exists() => 'Elimina primero su ronda de desempate.',
            $poll->parent_poll_id !== null && Play::query()->where('poll_id', $poll->parent_poll_id)->exists() => 'Pertenece a una quedada con partidas registradas.',
            default => null,
        };

        /*
    |--------------------------------------------------------------------------
    | Vista
    |--------------------------------------------------------------------------
    */

        // Ampliar una votación solo antes de recibir el primer voto.
        $canAddCandidates = in_array($poll->status, ['draft', 'open'], true)
            && $poll->tie_break_for_poll_id === null
            && ! $poll->votes()->exists();
        $meetup = $canAddCandidates && $poll->meetup_slot !== null ? $poll->meetup : null;
        $gameSuggestions = $meetup !== null && $meetup->created_by === (int) $poll->created_by
            ? MeetupGameSuggestions::forOrganizer($meetup, $poll->meetup_slot) : [];

        $participantCount = $poll->participants->count();
        $openingCapacity = $poll->status === 'draft' && $participantCount >= 2
            ? $this->candidateCapacityIssues($poll, $participantCount)
            : null;
        $additionCapacity = $addableGuests !== []
            ? $this->candidateCapacityIssues($poll, $participantCount + 1)
            : null;

        $availableGames = collect();
        if ($canAddCandidates) {
            $collectionIds = $poll->gameCollections
                ->where('created_by', request()->user()->id)
                ->pluck('id');

            $inPollCollections = fn ($query) => $query
                ->where('game_collections.created_by', request()->user()->id)
                ->whereIn('game_collections.id', $collectionIds);
            $proposedGameIds = $poll->status === 'draft' ? array_keys($gameSuggestions) : [];

            $availableGames = Game::query()
                ->select(['id', 'name', 'image_url', 'min_players', 'max_players'])
                ->withExists(['collections as in_poll_collections' => $inPollCollections])
                ->where('is_active', true)
                ->when($participantCount >= 2, fn ($query) => $query
                    ->where('min_players', '<=', $participantCount)
                    ->where('max_players', '>=', $participantCount))
                ->whereNotIn('id', $candidateGameIds)
                ->where(fn ($query) => $query
                    ->whereHas('collections', $inPollCollections)
                    ->orWhereIntegerInRaw('games.id', $proposedGameIds))
                ->orderBy('name')
                ->get();
        }

        return Inertia::render(
            'polls/show',
            [
                'canAddCandidates' => $canAddCandidates,
                'canRemoveCandidates' => $canAddCandidates && $poll->status === 'draft' && $candidateCount > 1,
                'canRemoveParticipants' => $canAddCandidates && $poll->status === 'draft'
                    && $poll->meetup_id !== null && $poll->participants->count() > 1,
                'canChangeVotingMode' => $canAddCandidates,
                'availableGames' => $availableGames,
                'sharedResultsUrl' => $poll->status === 'closed'
                    ? URL::signedRoute('vote.results.show', ['token' => $poll->token], absolute: false)
                    : null,
                'poll' => [
                    'id' => $poll->id,

                    'name' => $poll->name,

                    'token' => $poll->token,

                    'status' => $poll->status,

                    // Plazo para votar, en hora de Madrid para el formulario.
                    'voting_deadline' => $poll->voting_deadline_at
                        ?->setTimezone(self::DEADLINE_TIMEZONE)
                        ->format('Y-m-d\TH:i'),
                    'voting_deadline_label' => $poll->voting_deadline_at !== null
                        ? DeadlineLabel::for($poll->voting_deadline_at)
                        : null,
                    'voting_deadline_passed' => $poll->voting_deadline_at?->isPast() ?? false,

                    'is_second_game' => $poll->parent_poll_id !== null,
                    'session_position' => $meetupPosition
                        ?? ($poll->parent_poll_id !== null ? 2 : ($linkedPoll !== null ? 1 : null)),
                    'planned_second_game' => (bool) $poll->planned_second_game,

                    'can_create_tie_break' => $canCreateTieBreak,

                    'redo' => $canRedo ? [
                        'block_reason' => $redoBlockReason,
                        'requires_word' => $poll->status !== 'draft' || $poll->votes()->exists(),
                    ] : null,

                    'tie_break_poll' => $tieBreakOutcome !== null ? [
                        'id' => $tieBreakOutcome['poll_id'],
                        'status' => $tieBreakOutcome['status'],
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

                    'meetup_id' => $poll->meetup_id,
                    'game_suggestions' => $gameSuggestions,
                    'prepare_second_meetup_game_url' => $this->prepareSecondMeetupGameUrl($poll, $meetupPosition, $linkedPoll),
                    'meetup_attendance' => $meetupAttendance,
                    'addable_meetup_guests' => $addableGuests,
                    'meetup_guest_addition_error' => $additionCapacity['message'] ?? null,
                    'opening_candidate_error' => $openingCapacity['message'] ?? null,
                    'opening_meetup_error' => $poll->status === 'draft'
                        ? $this->openingMeetupError($poll, $poll->meetup)
                        : null,
                    'addition_incompatible_candidate_ids' => $additionCapacity['candidate_ids'] ?? [],
                    'opening_incompatible_candidate_ids' => $openingCapacity['candidate_ids'] ?? [],

                    'can_add_second_game' => $poll->meetup_id === null
                        && $poll->parent_poll_id === null
                        && $poll->tie_break_for_poll_id === null
                        && $poll->status === 'draft'
                        && $linkedPoll === null,

                    'participants_count' => $poll
                        ->participants
                        ->count(),

                    'voted_participants_count' => $votedParticipants,

                    'required_votes' => $requiredVoteCount,

                    'candidate_count' => $candidateCount,

                    'single_choice' => (bool) $poll->single_choice,
                    'ranking_slots' => $poll->ranking_slots,
                    'scoring_version' => (int) $poll->scoring_version,

                    'required_vote_count' => $requiredVoteCount,

                    'has_clear_winner' => $hasClearWinner,

                    'tie_break_outcome' => $tieBreakOutcome,
                    'can_draw_tie_break' => $canDrawTieBreak,

                    'plays' => $registeredPlays->map(fn ($play) => [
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
                            'is_winner' => $play->isIndividualWinner($player),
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
                                    'is_winner' => $registeredPlay->isIndividualWinner($player),
                                ])
                                ->values(),
                            'was_candidate' => $candidateGameIds->contains($registeredPlay->game_id),
                            'was_winner' => $winnerGameId !== null
                                && $winnerGameId === $registeredPlay->game_id,
                        ]
                        : null,

                    'collections' => $poll
                        ->gameCollections
                        ->map(
                            fn ($collection) => [
                                'id' => $collection->id,

                                'name' => $collection->name,
                            ]
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | PARTICIPANTES
                |--------------------------------------------------------------------------
                */

                    'participants' => $poll
                        ->participants
                        ->map(
                            function (
                                $participant
                            ) use (
                                $completedParticipants
                            ) {
                                return [
                                    'id' => $participant
                                        ->id,

                                    'display_name' => $participant
                                        ->display_name,

                                    'color' => $participant->player?->color,

                                    'vote_token' => $participant
                                        ->vote_token,

                                    'has_voted' => $completedParticipants->has($participant->id),
                                ];
                            }
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | CANDIDATOS
                |--------------------------------------------------------------------------
                */

                    'candidates' => $poll
                        ->candidates
                        ->map(
                            function (
                                $candidate
                            ) {
                                return [
                                    'id' => $candidate
                                        ->id,

                                    'note' => $candidate
                                        ->note,

                                    /*
                                     * Expansión prevista.
                                     */
                                    'expansion' => $candidate
                                        ->expansion
                                        ? [
                                            'id' => $candidate
                                                ->expansion
                                                ->id,

                                            'name' => $candidate
                                                ->expansion
                                                ->name,
                                        ]
                                        : null,

                                    'game' => [
                                        'id' => $candidate
                                            ->game
                                            ->id,

                                        'name' => $candidate
                                            ->game
                                            ->name,

                                        'image_url' => $candidate
                                            ->game
                                            ->image_url,

                                        'min_players' => $candidate
                                            ->game
                                            ->min_players,

                                        'max_players' => $candidate
                                            ->game
                                            ->max_players,

                                        'min_playtime' => $candidate
                                            ->game
                                            ->min_playtime,

                                        'max_playtime' => $candidate
                                            ->game
                                            ->max_playtime,

                                        'complexity' => $candidate
                                            ->game
                                            ->complexity,

                                        'game_mode' => $candidate
                                            ->game
                                            ->game_mode,

                                        'short_description' => $candidate
                                            ->game
                                            ->short_description,

                                        'ideal_player_counts' => $candidate->game->catalogPlayerRange()['ideal_player_counts'],
                                    ],
                                ];
                            }
                        )
                        ->values(),
                ],

                'has_clear_winner' => $hasClearWinner,

                'results' => $results,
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
        $redoMeetupId = $request->boolean('redo') ? $poll->meetup_id : null;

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

        if ($redoMeetupId !== null) {
            return redirect()
                ->to(route('meetups.show', ['meetup' => $redoMeetupId, 'focus' => 'preparar-juegos']).'#preparar-juegos')
                ->with('success', 'Votación borrada. Prepárala de nuevo cuando quieras.');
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
            ! array_key_exists('ranking_slots', $validated)
            && ! array_key_exists('single_choice', $validated)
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
                ! in_array($current->status, ['draft', 'open'], true)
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

            $collectionToAttach = null;
            if ($game === null && $current->status === 'draft' && $current->meetup_slot !== null) {
                $meetup = $current->meetup;
                $gameId = (int) $validated['game_id'];

                if ($meetup?->created_by === $userId
                    && isset(MeetupGameSuggestions::forOrganizer($meetup, $current->meetup_slot)[$gameId])) {
                    $game = MeetupGameSuggestions::games($meetup)->find($gameId);
                    $collectionToAttach = $game?->collections()
                        ->where('game_collections.created_by', $userId)
                        ->where('game_collections.is_public', true)
                        ->orderBy('game_collections.id')
                        ->value('game_collections.id');

                    if ($collectionToAttach === null) {
                        $game = null;
                    }
                }
            }

            if (! $game) {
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

            if ($collectionToAttach !== null) {
                $current->gameCollections()->syncWithoutDetaching([$collectionToAttach]);
            }

            $current->candidates()->create(['game_id' => $game->id]);

            return redirect()
                ->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Juego añadido a la votación.');
        });
    }

    public function removeCandidate(Request $request, Poll $poll, int $candidate): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $candidate, $userId) {
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft' || $current->tie_break_for_poll_id !== null
                || $current->votes()->exists()) {
                return back()->withErrors(['game_id' => 'Solo puedes quitar juegos de un borrador de votación.']);
            }

            $chosen = $current->candidates()->whereKey($candidate)->firstOrFail();
            $candidateCount = $current->candidates()->count();

            if ($candidateCount < 2) {
                return back()->withErrors(['game_id' => 'Añade otro juego antes de quitar el último candidato.']);
            }

            $chosen->delete();

            $slots = $current->requiredVoteCount($candidateCount);
            $maximum = max(1, min(3, $candidateCount - 2));
            if ($slots > $maximum) {
                $current->update([
                    'ranking_slots' => $maximum,
                    'single_choice' => $maximum === 1,
                ]);
            }

            return redirect()->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Juego retirado del borrador.');
        }, 3);
    }

    public function removeDraftParticipant(Request $request, Poll $poll, int $participant): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $participant, $userId) {
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft' || $current->meetup_id === null
                || $current->tie_break_for_poll_id !== null || $current->votes()->exists()) {
                return back()->withErrors(['poll' => 'Solo puedes quitar jugadores de un borrador vinculado a una partida.']);
            }

            $chosen = $current->participants()->whereKey($participant)->firstOrFail();
            if ($current->participants()->count() < 2) {
                return back()->withErrors(['poll' => 'El borrador debe conservar al menos un jugador.']);
            }

            $chosen->delete();

            return redirect()->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', "{$chosen->display_name} se ha retirado de la votación.");
        }, 3);
    }

    public function addConfirmedGuest(Request $request, Poll $poll, int $invitation): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $invitation, $userId) {
            $meetup = Meetup::query()->whereKey($poll->meetup_id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->where('meetup_id', $meetup->id)
                ->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft' || $current->tie_break_for_poll_id !== null
                || $meetup->status === 'cancelled') {
                return back()->withErrors(['poll' => 'Solo puedes añadir invitados a un borrador de una partida activa.']);
            }

            $guest = $meetup->invitations()->whereKey($invitation)
                ->whereHas('player', fn ($query) => $query
                    ->where('created_by', $userId)->where('is_active', true))
                ->first();

            if ($guest === null || ! MeetupPollAttendance::isConfirmed($current, $guest)) {
                return back()->withErrors(['poll' => 'Este jugador ya no tiene una confirmación disponible para este juego.']);
            }

            $destination = redirect()->route('polls.show', $this->pollReturnParameters($current));
            if ($current->participants()->where('player_id', $guest->player_id)->exists()) {
                return $destination;
            }

            $additionError = $this->candidateCapacityIssues($current, $current->participants()->count() + 1)['message'];
            if ($additionError !== null) {
                return back()->withErrors(['poll' => $additionError]);
            }

            $current->participants()->create([
                'player_id' => $guest->player_id,
                'display_name' => $guest->display_name,
            ]);

            return $destination->with('success', "{$guest->display_name} se ha añadido a la votación.");
        }, 3);
    }

    /** @return array{candidate_ids: list<int>, message: ?string} */
    private function candidateCapacityIssues(Poll $poll, int $playerCount): array
    {
        $poll->loadMissing('candidates.game:id,name,min_players,max_players');
        $incompatibleCandidates = $poll->candidates->filter(function ($candidate) use ($playerCount) {
            $game = $candidate->game;

            return $game !== null
                && ($playerCount < (int) $game->min_players || $playerCount > (int) $game->max_players);
        });

        if ($incompatibleCandidates->isEmpty()) {
            return ['candidate_ids' => [], 'message' => null];
        }

        $names = $incompatibleCandidates->map(fn ($candidate) => "«{$candidate->game->name}»")->join(', ', ' y ');
        $verb = $incompatibleCandidates->count() === 1 ? 'no admite' : 'no admiten';

        return [
            'candidate_ids' => array_map('intval', array_values($incompatibleCandidates->modelKeys())),
            'message' => "{$names} {$verb} {$playerCount} jugadores.",
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | ABRIR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function open(Request $request, Poll $poll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $userId) {
            // La quedada se bloquea antes que la votación, en el mismo orden
            // que al cambiar el modo sin votación, para que no se crucen.
            $meetup = $poll->meetup_id !== null
                ? Meetup::query()->whereKey($poll->meetup_id)->lockForUpdate()->first()
                : null;

            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft') {
                return back();
            }

            $meetupError = $this->openingMeetupError($current, $meetup);
            if ($meetupError !== null) {
                return back()->withErrors(['poll' => $meetupError]);
            }

            if ($current->voting_deadline_at?->isPast()) {
                return back()->withErrors([
                    'poll' => 'El plazo para votar ya ha pasado. Cámbialo o quítalo antes de abrir la votación.',
                ]);
            }

            $playerCount = $current->participants()->count();
            if ($playerCount < 2 || ! $current->candidates()->exists()) {
                return back()->withErrors([
                    'poll' => 'La votación necesita al menos 2 participantes y 1 juego.',
                ]);
            }

            $candidateError = $this->candidateCapacityIssues($current, $playerCount)['message'];
            if ($candidateError !== null) {
                return back()->withErrors(['poll' => $candidateError]);
            }

            $current->update(['status' => 'open']);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollOpened($current));

            return redirect()->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Votación abierta correctamente.');
        }, 3);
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
                        fn ($query) => $query->where(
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
                'collection_ids' => 'Una de las colecciones seleccionadas no es válida.',
            ]);
        }

        $playerIds =
            collect(
                (array) $validated['player_ids']
            )
                ->map(
                    fn ($id) => (int) $id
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
                ->select(['id', 'name'])
                ->withCount(['plays as total_plays' => fn ($query) => $query
                    ->where('created_by', $userId)])
                ->get();

        if ($games->isEmpty()) {
            return response()->json(['recommendations' => []]);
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

        return response()->json([
            'recommendations' => $recommendations,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CERRAR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    /**
     * Pone, cambia o quita el plazo para votar. Al vencer, la votación se
     * cierra sola si hay algún voto completo.
     */
    public function updateDeadline(Request $request, Poll $poll): RedirectResponse
    {
        abort_unless((int) $poll->created_by === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'voting_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'voting_deadline_at.date_format' => 'Indica el día y la hora del plazo.',
        ]);

        $deadline = null;
        if (! empty($validated['voting_deadline_at'])) {
            $deadline = CarbonImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $validated['voting_deadline_at'],
                self::DEADLINE_TIMEZONE
            );

            if ($deadline === null || $deadline->lessThanOrEqualTo(now()->addMinutes(5))) {
                throw ValidationException::withMessages([
                    'voting_deadline_at' => 'El plazo tiene que ser dentro de al menos 5 minutos.',
                ]);
            }

            $deadline = $deadline->utc();
        }

        DB::transaction(function () use ($poll, $deadline): void {
            $current = Poll::query()->whereKey($poll->id)->lockForUpdate()->firstOrFail();

            if (! in_array($current->status, ['draft', 'open'], true)) {
                throw ValidationException::withMessages([
                    'voting_deadline_at' => 'La votación ya está cerrada.',
                ]);
            }

            $current->update(['voting_deadline_at' => $deadline]);
        });

        return back()->with('success', $deadline === null
            ? 'Plazo para votar quitado.'
            : 'Plazo para votar guardado.');
    }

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

            $required = $current->requiredVoteCount(
                $current->candidates()->count()
            );

            if ($required === 0) {
                return back()->withErrors([
                    'poll' => 'La votación no tiene juegos candidatos.',
                ]);
            }

            if (! $current->participants()->withCompletedVote($required)->exists()) {
                return back()->withErrors([
                    'poll' => 'Todavía no ha completado su voto ningún participante.',
                ]);
            }

            $current->update(['status' => 'closed']);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollDecided($current));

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

    /**
     * Una votación en borrador solo se abre si su quedada sigue esperándola:
     * con votación, sin cancelar, sin pasar la fecha y con ese juego
     * todavía programado.
     */
    private function openingMeetupError(Poll $poll, ?Meetup $meetup): ?string
    {
        if ($meetup === null || $poll->meetup_slot === null) {
            return null;
        }

        if ($meetup->skip_voting) {
            return 'Esta quedada está marcada sin votación. Activa la votación en la quedada para poder abrirla.';
        }

        return $this->meetupPollPreparationError($meetup, (int) $poll->meetup_slot);
    }

    private function meetupPollPreparationError(Meetup $meetup, int $slot): ?string
    {
        return match (true) {
            $meetup->status === 'cancelled' => 'La partida está cancelada.',
            $meetup->hasPassed() => 'Ya ha pasado la fecha de la partida.',
            $slot === 2 && ! $meetup->has_second_game => 'La segunda partida ya no está programada.',
            default => null,
        };
    }

    private function prepareSecondMeetupGameUrl(Poll $poll, ?int $position, ?Poll $linkedPoll): ?string
    {
        if ($position !== 1 || $linkedPoll !== null || $poll->meetup === null
            || $this->meetupPollPreparationError($poll->meetup, 2) !== null) {
            return null;
        }

        return route('polls.create', ['meetup_id' => $poll->meetup_id, 'meetup_slot' => 2], false);
    }

    /** @return Builder<Poll> */
    private function meetupPoll(Meetup $meetup, int $slot): Builder
    {
        return Poll::query()
            ->where('created_by', $meetup->created_by)
            ->where('meetup_id', $meetup->id)
            ->where('meetup_slot', $slot);
    }

    private function meetupPollParent(
        Meetup $meetup,
        int $slot
    ): ?Poll {
        if ($slot !== 2) {
            return null;
        }

        return $this->meetupPoll($meetup, 1)
            ->where('status', 'draft')
            ->whereNull('parent_poll_id')
            ->whereNull('tie_break_for_poll_id')
            ->whereDoesntHave('secondGamePoll')
            ->first();
    }

    /** @return array{poll: Poll, back?: string, from?: 'meetup'} */
    private function pollReturnParameters(Poll $poll): array
    {
        return [
            'poll' => $poll,
            ...PollReturn::query(request()->query('back')),
            ...($poll->meetup_id !== null && request()->query('from') === 'meetup' ? ['from' => 'meetup'] : []),
        ];
    }
}
