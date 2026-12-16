<?php

namespace App\Http\Controllers;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\PollDecision;
use App\Support\PollReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlayController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | HISTORIAL GENERAL
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): Response
    {
        $plays = Play::query()
            ->where(
                'created_by',
                $request->user()->id
            )
            ->with([
                'game:id,name,image_url',
                'players' => fn ($query) => $query->select('players.id', 'players.name'),
                'expansion:id,name',
                'poll' => fn ($query) => $query
                    ->where('created_by', $request->user()->id)
                    ->select('id', 'name'),
            ])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->get(['id', 'game_id', 'expansion_id', 'poll_id', 'played_at', 'notes', 'team_result']);

        $uniqueGames = $plays
            ->pluck('game_id')
            ->unique()
            ->count();

        $uniquePlayers = $plays
            ->flatMap(
                fn ($play) => $play->players->pluck('id')
            )
            ->unique()
            ->count();

        return Inertia::render('plays/index', [
            'plays' => $plays
                ->map(function ($play) {
                    return [
                        'id' => $play->id,

                        'played_at' => $play
                            ->played_at
                            ->format('Y-m-d'),

                        'notes' => $play->notes,

                        'team_result' => $play->team_result,

                        'poll' => $play->poll?->only(['id', 'name']),

                        'game' => [
                            'id' => $play->game->id,

                            'name' => $play->game->name,

                            'image_url' => $play
                                ->game
                                ->image_url,
                        ],

                        'expansion' => $play->expansion
                            ? [
                                'id' => $play
                                    ->expansion
                                    ->id,

                                'name' => $play
                                    ->expansion
                                    ->name,
                            ]
                            : null,

                        'players' => $play->players
                            ->map(
                                fn ($player) => [
                                    'id' => $player->id,

                                    'name' => $player->name,

                                    'is_winner' => $play->isIndividualWinner($player),
                                ]
                            )
                            ->values(),
                    ];
                })
                ->values(),

            'stats' => [
                'total_plays' => $plays->count(),

                'unique_games' => $uniqueGames,

                'unique_players' => $uniquePlayers,
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTRAR PARTIDA DESDE VOTACIÓN
    |--------------------------------------------------------------------------
    */
    /*
|--------------------------------------------------------------------------
| REGISTRAR PARTIDA MANUALMENTE
|--------------------------------------------------------------------------
*/

    public function create(
        Request $request
    ): Response {
        /*
    |--------------------------------------------------------------------------
    | Juegos
    |--------------------------------------------------------------------------
    */

        $games = $this->registrationGames((int) $request->user()->id)
            ->get()
            ->map(
                function ($game) {
                    return [
                        'id' => $game->id,

                        'name' => $game->name,

                        'image_url' => $game->image_url,

                        'uses_team_result' => $game->usesTeamResult(),

                        'expansions' => $game
                            ->expansions
                            ->map(
                                fn ($expansion) => [
                                    'id' => $expansion->id,

                                    'name' => $expansion->name,
                                ]
                            )
                            ->values(),
                    ];
                }
            )
            ->values();

        /*
    |--------------------------------------------------------------------------
    | Jugadores
    |--------------------------------------------------------------------------
    */

        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        /*
    |--------------------------------------------------------------------------
    | Juego preseleccionado
    |--------------------------------------------------------------------------
    |
    | Esto nos permitirá entrar desde la ficha:
    |
    | /plays/create?game_id=4
    |
    */

        $selectedGameId =
            $request->integer(
                'game_id'
            ) ?: null;

        /*
     * No aceptamos un ID que no forme parte
     * de los juegos disponibles.
     */
        if (
            $selectedGameId !== null &&
            ! $games->contains(
                'id',
                $selectedGameId
            )
        ) {
            $selectedGameId = null;
        }

        // Solo preseleccionar jugadores activos de la cuenta actual.
        $selectedPlayerId = $request->integer('player_id') ?: null;
        if (
            $selectedPlayerId !== null &&
            ! $players->contains('id', $selectedPlayerId)
        ) {
            $selectedPlayerId = null;
        }

        // Partida de una quedada sin votación: se registra para esa quedada.
        $meetup = $request->filled('meetup')
            ? $this->skipVotingMeetup((int) $request->user()->id, $request->integer('meetup'))
            : null;

        return Inertia::render(
            'plays/create-manual',
            [
                'games' => $games,

                'players' => $players,

                'meetup' => $meetup === null ? null : [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->toDateString(),
                ],

                // Quedadas sin votación recientes, para elegir a cuál pertenece
                // una partida registrada desde fuera de la quedada.
                'meetupOptions' => $this->meetupOptions((int) $request->user()->id),

                'selected_game_id' => $selectedGameId,
                'selected_player_id' => $selectedPlayerId,
                'submissionKey' => (string) Str::uuid(),
            ]
        );
    }

    private function hasRegisteredPlays(Poll $poll): bool
    {
        // El historial puede contener partidas antiguas vinculadas a la ronda auxiliar.
        $rounds = Poll::query()
            ->where('created_by', $poll->created_by)
            ->where('tie_break_for_poll_id', $poll->id)
            ->select('id');

        return Play::query()
            ->where('created_by', $poll->created_by)
            ->where(fn ($query) => $query->where('poll_id', $poll->id)
                ->orWhereIn('poll_id', $rounds))
            ->exists();
    }

    public function createFromPoll(
        Request $request,
        Poll $poll
    ): Response|RedirectResponse {
        $userId = (int) $request->user()->id;

        abort_unless(
            $poll->created_by ===
                $userId,
            403
        );

        abort_unless(
            $poll->status ===
                'closed',
            404
        );

        // La partida pertenece a la votación original,
        // no a la ronda auxiliar de desempate.
        if ($poll->tie_break_for_poll_id !== null) {
            return redirect()->route('plays.create-from-poll', [
                'poll' => $poll->tie_break_for_poll_id,
                ...$this->pollReturnQuery($request),
            ]);
        }

        if ($this->hasRegisteredPlays($poll)) {
            return redirect()
                ->route('polls.show', [$poll, ...$this->pollReturnQuery($request)])
                ->withErrors([
                    'play' => 'Las partidas de esta votación ya han sido registradas.',
                ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Cargar candidatos + expansión prevista
    |--------------------------------------------------------------------------
    */

        $poll->load([
            'participants:id,poll_id,player_id,display_name',
            'candidates.expansion:id,is_active',
            'candidates.game:id,name',
        ]);

        $decision = PollDecision::resolve($poll, PollDecision::voteCounts($poll->candidates->modelKeys()));
        $winnerCandidate = $poll->candidates->find($decision['winner_id']);
        $hasClearWinner = $winnerCandidate !== null;
        $hasRecordedVotes = $hasClearWinner || $decision['is_tied'];

        $initialGameId = $winnerCandidate?->game_id;
        $initialExpansionId = $winnerCandidate?->expansion?->is_active
            ? $winnerCandidate->expansion_id
            : null;

        $initialPlayerIds = $poll->participants
            ->pluck('player_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        // Mantener los participantes de la votación (incluidos los inactivos)
        // y ofrecer además los jugadores habituales activos de esta cuenta.
        // Los participantes iniciales siguen siendo exclusivamente los de la votación.
        $pollPlayers = $poll->participants
            ->filter(fn ($participant) => $participant->player_id !== null)
            ->map(fn ($participant) => [
                'id' => (int) $participant->player_id,
                'name' => $participant->display_name,
            ])
            ->values();

        $otherActivePlayers = Player::query()
            ->where('created_by', $userId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($player) => [
                'id' => (int) $player->id,
                'name' => $player->name,
            ]);

        $players = $pollPlayers
            ->concat($otherActivePlayers)
            ->unique('id')
            ->values();

        $candidates = $poll->candidates
            ->map(fn ($candidate) => [
                'id' => $candidate->id,
                'game' => [
                    'id' => $candidate->game_id,
                    'name' => $candidate->game->name,
                ],
                'planned_expansion_id' => $candidate->expansion?->is_active
                    ? $candidate->expansion_id
                    : null,
            ])
            ->values();

        $candidatesByGame = $poll->candidates->keyBy('game_id');

        $games = $this->registrationGames($userId)
            ->get()
            ->map(function ($game) use ($candidatesByGame) {
                $candidate = $candidatesByGame->get($game->id);

                return [
                    'id' => $game->id,
                    'name' => $game->name,
                    'image_url' => $game->image_url,
                    'uses_team_result' => $game->usesTeamResult(),
                    'planned_expansion_id' => $candidate?->expansion?->is_active
                        ? $candidate->expansion_id
                        : null,
                    'expansions' => $game->expansions
                        ->map(fn ($expansion) => [
                            'id' => $expansion->id,
                            'name' => $expansion->name,
                        ])
                        ->values(),
                ];
            })
            ->values();

        if (! $games->contains('id', $initialGameId)) {
            $initialGameId = null;
            $initialExpansionId = null;
        }

        $meetup = $poll->meetup_id !== null
            ? $poll->meetup()->where('created_by', $userId)->first(['starts_on', 'timezone', 'status'])
            : null;
        $scheduledDate = $meetup?->starts_on?->toDateString();
        $initialPlayedAt = $scheduledDate !== null
            && $meetup->status !== 'cancelled'
            && $scheduledDate <= now($meetup->timezone)->toDateString()
                ? $scheduledDate
                : null;

        return Inertia::render('plays/create', [
            'poll' => [
                'id' => $poll->id,
                'name' => $poll->name,
                'has_clear_winner' => $hasClearWinner,
                'has_recorded_votes' => $hasRecordedVotes,
            ],
            'candidates' => $candidates,
            'players' => $players,
            'games' => $games,
            'initial_played_at' => $initialPlayedAt,
            'meetup_return_url' => $this->meetupRegistrationReturnUrl($request, $poll->id),
            'defaults' => [
                'game_ids' => $initialGameId !== null
                    ? [$initialGameId]
                    : [],
                'expansion_ids' => $initialGameId !== null && $initialExpansionId !== null
                    ? [$initialGameId => $initialExpansionId]
                    : [],
                'player_ids' => $initialPlayerIds,
                'played_at' => $initialPlayedAt ?? now()->toDateString(),
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | GUARDAR PARTIDA
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array<int, int|string>  $playerIds
     * @param  array<int, int|string>  $winnerIds
     * @return array<int, array{is_winner: bool}>
     */
    private function playerWinnerSync(
        array $playerIds,
        array $winnerIds
    ): array {
        $winners = array_fill_keys($winnerIds, true);
        $result = [];

        foreach ($playerIds as $playerId) {
            $id = (int) $playerId;
            $result[$id] = [
                'is_winner' => isset($winners[$id]),
            ];
        }

        return $result;
    }

    /** @return array{back?: string} */
    private function pollReturnQuery(Request $request): array
    {
        return PollReturn::query($request->query('back'));
    }

    private function meetupRegistrationReturnUrl(Request $request, int $pollId): ?string
    {
        if ($request->query('from') !== 'meetup') {
            return null;
        }

        $meetupId = Meetup::query()
            ->where('created_by', $request->user()->id)
            ->whereHas('polls', fn ($query) => $query->whereKey($pollId))
            ->value('id');

        return $meetupId !== null
            ? route('meetups.show', ['meetup' => $meetupId, 'focus' => 'preparar-juegos'], false).'#preparar-juegos'
            : null;
    }

    public function store(
        Request $request
    ): RedirectResponse {
        $userId =
            (int) $request->user()->id;

        $validated =
            $request->validate([
                'submission_key' => ['nullable', 'uuid'],

                'game_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'game_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:games,id',
                ],

                'expansion_ids' => [
                    'nullable',
                    'array',
                ],

                'expansion_ids.*' => [
                    'nullable',
                    'integer',
                    'exists:expansions,id',
                ],

                'played_at' => [
                    'required',
                    'date',
                ],

                'player_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'team_results' => ['sometimes', 'array'],
                'team_results.*' => ['nullable', 'in:won,lost'],
                'winner_player_ids' => ['sometimes', 'array'],
                'winner_player_ids.*' => ['array'],
                'winner_player_ids.*.*' => [
                    'integer',
                    'exists:players,id',
                ],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

                'poll_id' => [
                    'nullable',
                    'integer',
                    'exists:polls,id',
                ],

                'meetup_id' => [
                    'nullable',
                    'integer',
                ],
            ]);

        $meetup = null;
        if (! empty($validated['meetup_id'])) {
            $meetup = empty($validated['poll_id'])
                ? $this->skipVotingMeetup($userId, (int) $validated['meetup_id'])
                : null;

            if ($meetup === null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'La quedada seleccionada no está disponible.',
                ]);
            }
        }

        // Las partidas de votaciones mantienen su proteccion original.
        $submissionKey = empty($validated['poll_id'])
            ? ($validated['submission_key'] ?? null)
            : null;

        if ($submissionKey !== null) {
            if (count($validated['game_ids']) !== 1) {
                throw ValidationException::withMessages([
                    'game_ids' => 'Registra una sola partida por formulario manual.',
                ]);
            }

            if ($this->manualSubmissionExists($userId, $submissionKey)) {
                return $this->manualSubmissionAlreadyRegistered();
            }
        }

        $gameIds = collect((array) $validated['game_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        /*
         * Todos los juegos deben pertenecer a alguna
         * colección del usuario.
         */
        $ownedGames =
            Game::query()
                ->whereKey(
                    $gameIds->all()
                )
                ->whereHas(
                    'collections',
                    fn ($query) => $query->where(
                        'game_collections.created_by',
                        $userId
                    )
                )
                ->get(['id', 'game_mode', 'game_modes'])
                ->keyBy('id');

        if ($ownedGames->count() !== $gameIds->count()) {
            throw ValidationException::withMessages([
                'game_ids' => 'El juego seleccionado no pertenece a tu colección.',
            ]);
        }

        /*
         * Todos los jugadores deben existir
         * y pertenecer al usuario autenticado.
         */
        $playerIds =
            collect(
                (array) $validated['player_ids']
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $existingPlayers =
            Player::query()
                ->where('created_by', $userId)
                ->whereIn(
                    'id',
                    $playerIds
                )
                ->count();

        if (
            $existingPlayers
            !== $playerIds->count()
        ) {
            throw ValidationException::withMessages([
                'player_ids' => 'Alguno de los jugadores seleccionados no existe.',
            ]);
        }

        $teamResults = [];

        foreach ($validated['team_results'] ?? [] as $gameId => $teamResult) {
            if (! ctype_digit((string) $gameId) || ! $gameIds->containsStrict((int) $gameId)
                || ($teamResult !== null && ! $ownedGames->get((int) $gameId)->usesTeamResult())) {
                throw ValidationException::withMessages([
                    'team_results' => 'El resultado del equipo debe corresponder a un juego cooperativo seleccionado.',
                ]);
            }

            $teamResults[(int) $gameId] = $teamResult;
        }

        // Los ganadores deben ser participantes de la partida.
        // Cada juego puede tener ganadores distintos.
        $winnerGroups = [];

        foreach ($validated['winner_player_ids'] ?? [] as $gameId => $winners) {
            if (
                ! ctype_digit((string) $gameId)
                || ! $gameIds->contains((int) $gameId)
            ) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'Los ganadores deben corresponder a un juego seleccionado.',
                ]);
            }

            if ($winners !== [] && $ownedGames->get((int) $gameId)->usesTeamResult()) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'En las partidas cooperativas se registra el resultado del equipo.',
                ]);
            }

            $winnerIds = array_map('intval', $winners);

            if (
                count($winnerIds) !== count(array_unique($winnerIds))
                || count(array_diff($winnerIds, $playerIds->all())) > 0
            ) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'Solo puedes marcar como ganadores a los participantes.',
                ]);
            }

            $winnerGroups[(int) $gameId] = $winnerIds;
        }

        /*
         * Si procede de una votación:
         *
         * - debe ser nuestra
         * - debe estar cerrada
         */
        $pollId =
            isset($validated['poll_id'])
                ? (int) $validated['poll_id']
                : null;

        /** @var list<Play> $createdPlays */
        $createdPlays = [];

        try {
            $registered = DB::transaction(function () use (
                $userId,
                $gameIds,
                $pollId,
                $validated,
                $playerIds,
                $winnerGroups,
                $teamResults,
                $submissionKey,
                $meetup,
                &$createdPlays
            ): bool {
                // La quedada se vuelve a leer bloqueada: si entretanto dejó de
                // ser sin votación (o se canceló), la partida no se vincula.
                // Mismo bloqueo que al cambiar la modalidad.
                if ($meetup !== null && ! Meetup::query()
                    ->whereKey($meetup->id)
                    ->where('created_by', $userId)
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'meetup_id' => 'La quedada seleccionada no está disponible.',
                    ]);
                }

                if ($pollId) {
                    $poll = Poll::query()
                        ->whereKey($pollId)
                        ->where('created_by', $userId)
                        ->where('status', 'closed')
                        ->lockForUpdate()
                        ->first();

                    if (! $poll) {
                        throw ValidationException::withMessages([
                            'poll_id' => 'La votación seleccionada no está disponible.',
                        ]);
                    }

                    if ($poll->tie_break_for_poll_id !== null) {
                        throw ValidationException::withMessages([
                            'poll_id' => 'Registra la partida desde la votación original.',
                        ]);
                    }

                    if ($this->hasRegisteredPlays($poll)) {
                        return false;
                    }
                }

                $expansionIds = $validated['expansion_ids'] ?? [];

                foreach ($gameIds as $gameId) {
                    $expansionId = $expansionIds[$gameId] ?? null;

                    if ($expansionId !== null) {
                        $expansionId = (int) $expansionId;
                        $belongsToGame = Expansion::whereKey($expansionId)
                            ->where('game_id', $gameId)
                            ->exists();

                        if (! $belongsToGame) {
                            throw ValidationException::withMessages([
                                'expansion_ids' => 'La expansión seleccionada no pertenece al juego correspondiente.',
                            ]);
                        }
                    }

                    $play = Play::create([
                        'created_by' => $userId,
                        'game_id' => $gameId,
                        'expansion_id' => $expansionId,
                        'poll_id' => $pollId,
                        'meetup_id' => $meetup?->id,
                        'submission_key' => $submissionKey,
                        'played_at' => $validated['played_at'],
                        'notes' => $validated['notes'] ?? null,
                        'team_result' => $teamResults[$gameId] ?? null,
                    ]);

                    $play->players()->sync(
                        $this->playerWinnerSync(
                            $playerIds->all(),
                            $winnerGroups[$gameId] ?? []
                        )
                    );

                    $createdPlays[] = $play;
                }

                return true;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Si dos solicitudes llegan simultaneamente, el indice unico
            // garantiza que solamente una pueda registrar la partida.
            if ($submissionKey !== null &&
                $this->manualSubmissionExists($userId, $submissionKey)) {
                return $this->manualSubmissionAlreadyRegistered();
            }

            throw $exception;
        }

        if ($registered && $createdPlays !== []) {
            rescue(fn () => app(MeetupGuestNotifier::class)->playsRecorded(new EloquentCollection($createdPlays)));
        }

        if (! $registered) {
            return redirect()
                ->route('polls.show', [$pollId, ...$this->pollReturnQuery($request)])
                ->withErrors([
                    'play' => 'Las partidas de esta votación ya han sido registradas.',
                ]);
        }

        if ($pollId) {
            $meetupReturnUrl = $this->meetupRegistrationReturnUrl($request, $pollId);
            $redirect = $meetupReturnUrl !== null
                ? redirect()->to($meetupReturnUrl)
                : redirect()->route('polls.show', [$pollId, ...$this->pollReturnQuery($request)]);

            return $redirect->with(
                'success',
                $gameIds->count() > 1
                    ? 'Partidas registradas correctamente.'
                    : 'Partida registrada correctamente.'
            );
        }

        // Si la partida se registra desde la ficha del juego,
        // regresar a ella conservando los filtros originales.
        // Nunca aceptar destinos externos ni fichas de otros juegos.
        $back = $request->query('back');

        $gamePath = $gameIds->count() === 1
            ? route('games.show', $gameIds->first(), false)
            : null;

        $returnsToPlayer = is_string($back) && str_starts_with($back, '/players/')
            && $playerIds->contains(fn (int $id): bool => $back === route('players.show', $id, false));

        if ($back === '/plays' || $returnsToPlayer || (
            is_string($back) &&
            $gamePath !== null &&
            ($back === $gamePath || str_starts_with($back, $gamePath.'?'))
        )) {
            return redirect()->to($back)->with(
                'success',
                'Partida registrada correctamente.'
            );
        }

        // Sin otro destino pedido, de vuelta a la quedada de la partida.
        if ($meetup !== null) {
            return redirect()
                ->route('meetups.show', $meetup)
                ->with('success', 'Partida registrada en la quedada.');
        }

        return redirect()
            ->route(
                'games.index'
            )
            ->with(
                'success',
                'Partida registrada correctamente.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | EDITAR PARTIDA
    |--------------------------------------------------------------------------
    */

    /**
     * Quedada propia sin votación, abierta o cerrada, a la que se puede
     * asociar una partida manual.
     */
    /**
     * Quedadas sin votación recientes del propietario, para elegir a cuál
     * pertenece una partida manual. La ya asociada se incluye siempre.
     *
     * @return list<array{id: int, name: string, starts_on: string}>
     */
    private function meetupOptions(int $userId, ?int $currentMeetupId = null): array
    {
        return array_values(Meetup::query()
            ->where('created_by', $userId)
            ->where(fn ($query) => $query
                ->where(fn ($compatible) => $compatible
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->whereBetween('starts_on', [
                        now('Europe/Madrid')->subDays(30)->toDateString(),
                        now('Europe/Madrid')->addDay()->toDateString(),
                    ]))
                ->when($currentMeetupId !== null, fn ($current) => $current->orWhere('id', $currentMeetupId)))
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get(['id', 'name', 'starts_on'])
            ->map(fn (Meetup $option) => [
                'id' => $option->id,
                'name' => $option->name,
                'starts_on' => $option->starts_on->toDateString(),
            ])
            ->all());
    }

    private function skipVotingMeetup(int $userId, int $meetupId): ?Meetup
    {
        return Meetup::query()
            ->whereKey($meetupId)
            ->where('created_by', $userId)
            ->where('skip_voting', true)
            ->whereIn('status', ['open', 'closed'])
            ->first();
    }

    /** @phpstan-impure */
    private function manualSubmissionExists(int $userId, string $key): bool
    {
        return Play::query()
            ->where('created_by', $userId)
            ->where('submission_key', $key)
            ->whereNull('poll_id')
            ->exists();
    }

    private function manualSubmissionAlreadyRegistered(): RedirectResponse
    {
        return redirect()
            ->route('plays.index')
            ->with('success', 'Esta partida ya estaba registrada. No se ha duplicado.');
    }

    /** @return array{url: string, back: string|null, from?: string}|null */
    private function editPollReturn(Request $request, Play $play): ?array
    {
        $origin = $request->query('from');
        if (! in_array($origin, ['poll', 'meetup'], true)) {
            return null;
        }

        $poll = $play->poll()
            ->where('created_by', $request->user()->id)
            ->first(['id', 'meetup_id']);
        if ($poll === null) {
            return null;
        }

        if ($origin === 'meetup' && $poll->meetup_id !== null) {
            return [
                'url' => route('polls.show', ['poll' => $poll, 'from' => 'meetup']),
                'back' => null,
                'from' => 'meetup',
            ];
        }

        if ($request->query('back') === '/plays') {
            return [
                'url' => route('polls.show', [$play->poll_id, 'from' => 'history']),
                'back' => '/plays',
            ];
        }

        $query = $this->pollReturnQuery($request);

        return [
            'url' => route('polls.show', [$play->poll_id, ...$query]),
            'back' => $query['back'] ?? null,
        ];
    }

    private function editGameReturn(Request $request, Play $play): ?string
    {
        $back = $request->query('back');
        $path = route('games.show', $play->game_id, false);

        if (! is_string($back) || ($back !== $path && ! str_starts_with($back, $path.'?'))) {
            return null;
        }

        $isOwned = $play->game()->whereHas('collections', fn ($query) => $query
            ->where('game_collections.created_by', $request->user()->id))->exists();

        return $isOwned ? $back : null;
    }

    /** @return Builder<Game> */
    private function registrationGames(int $userId): Builder
    {
        return Game::query()
            ->select(['id', 'name', 'image_url', 'game_mode', 'game_modes'])
            ->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $userId))
            ->with(['expansions' => fn ($query) => $query
                ->select(['id', 'game_id', 'name'])
                ->where('is_active', true)
                ->orderBy('name')])
            ->orderBy('name');
    }

    /** @return Builder<Game> */
    private function editableGames(Play $play, int $userId): Builder
    {
        return Game::query()->where(fn ($query) => $query
            ->whereKey($play->game_id)
            ->orWhereHas('collections', fn ($collections) => $collections
                ->where('game_collections.created_by', $userId)));
    }

    private function editVersion(Play $play): string
    {
        // Las victorias pueden cambiar en la tabla intermedia sin tocar updated_at.
        $participants = [];
        foreach ($play->players as $player) {
            $participants[$player->id] = (bool) data_get($player, 'pivot.is_winner');
        }
        ksort($participants);

        return hash_hmac('sha256', json_encode([
            'play-edit', $play->id, $play->poll_id, $play->meetup_id,
            $play->game_id, $play->expansion_id, $play->played_at->toDateString(),
            $play->notes, $play->team_result, $participants,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function edit(
        Request $request,
        Play $play
    ): Response {
        abort_unless(
            $play->created_by ===
                $request->user()->id,
            403
        );

        $play->load([
            'players',
            'game',
            'expansion',
        ]);

        $userId = (int) $request->user()->id;

        $games = $this->editableGames($play, $userId)
            ->with([
                'expansions' => function ($query) use ($play) {
                    $query
                        ->where(fn ($expansions) => $expansions
                            ->where('is_active', true)
                            ->orWhere('id', $play->expansion_id))
                        ->orderBy('name');
                },
            ])
            ->orderBy('name')
            ->get()
            ->map(
                function ($game) {
                    return [
                        'id' => $game->id,

                        'name' => $game->name,

                        'image_url' => $game->image_url,

                        'uses_team_result' => $game->usesTeamResult(),

                        'expansions' => $game->expansions
                            ->map(
                                fn (
                                    $expansion
                                ) => [
                                    'id' => $expansion
                                        ->id,

                                    'name' => $expansion
                                        ->name,
                                ]
                            )
                            ->values(),
                    ];
                }
            )
            ->values();

        $players = Player::query()
            ->where('created_by', $userId)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        return Inertia::render(
            'plays/edit',
            [
                'pollReturn' => $this->editPollReturn($request, $play),
                'gameReturn' => $this->editGameReturn($request, $play),
                'play' => [
                    'id' => $play->id,
                    'version' => $this->editVersion($play),

                    'game_id' => $play->game_id,

                    'expansion_id' => $play->expansion_id,

                    'played_at' => $play
                        ->played_at
                        ->format(
                            'Y-m-d'
                        ),

                    'notes' => $play->notes,

                    'team_result' => $play->team_result,

                    // Solo las partidas manuales eligen quedada; las de una
                    // votación siguen la suya.
                    'is_manual' => $play->poll_id === null,
                    'meetup_id' => $play->meetup_id,

                    'player_ids' => $play->players
                        ->pluck('id')
                        ->values(),

                    'winner_player_ids' => $play->players
                        ->filter(fn ($player) => $play->isIndividualWinner($player))
                        ->pluck('id')
                        ->values(),
                ],

                'games' => $games,

                'players' => $players,

                'meetupOptions' => $play->poll_id === null
                    ? $this->meetupOptions($userId, $play->meetup_id)
                    : [],
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR PARTIDA
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        Play $play
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        abort_unless(
            $play->created_by ===
                $userId,
            403
        );

        $validated =
            $request->validate([
                'play_version' => [
                    $request->headers->has('X-Inertia') ? 'required' : 'sometimes',
                    'string',
                    'size:64',
                ],
                'game_id' => [
                    'required',
                    'integer',
                    'exists:games,id',
                ],

                'expansion_id' => [
                    'nullable',
                    'integer',
                    'exists:expansions,id',
                ],

                'played_at' => [
                    'required',
                    'date',
                ],

                'player_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'team_result' => ['sometimes', 'nullable', 'in:won,lost'],
                'winner_player_ids' => ['sometimes', 'array'],
                'winner_player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

                // Sin el campo, la partida conserva su quedada.
                'meetup_id' => ['sometimes', 'nullable', 'integer'],
            ], [
                'play_version.required' => 'Actualiza la partida antes de guardar.',
            ]);

        /*
         * Comprobar que todos los jugadores
         * pertenecen al usuario autenticado.
         */
        $ownedPlayersCount = Player::query()
            ->where('created_by', $userId)
            ->whereIn('id', $validated['player_ids'])
            ->count();

        if ($ownedPlayersCount !== count($validated['player_ids'])) {
            throw ValidationException::withMessages([
                'player_ids' => 'Solo puedes seleccionar jugadores de tu cuenta.',
            ]);
        }

        // Quedada: solo en partidas manuales. Se conserva la actual aunque ya
        // no sea elegible; otra nueva tiene que ser propia y sin votación.
        $meetupId = $play->meetup_id;
        if (array_key_exists('meetup_id', $validated)) {
            $requested = $validated['meetup_id'] === null ? null : (int) $validated['meetup_id'];

            if ($play->poll_id !== null && $requested !== null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'Esta partida es de una votación: su quedada no se cambia.',
                ]);
            }

            if ($requested !== null && $requested !== (int) $play->meetup_id
                && $this->skipVotingMeetup($userId, $requested) === null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'La quedada seleccionada no está disponible.',
                ]);
            }

            $meetupId = $play->poll_id === null ? $requested : $play->meetup_id;
        }

        $game = $this->editableGames($play, $userId)
            ->findOrFail((int) $validated['game_id']);

        $expansionId = $validated['expansion_id'] ?? null;

        if ($expansionId) {
            $validExpansion = $game
                ->expansions()
                ->whereKey($expansionId)
                ->exists();

            if (! $validExpansion) {
                throw ValidationException::withMessages([
                    'expansion_id' => 'La expansión seleccionada no pertenece a este juego.',
                ]);
            }
        }

        $sameGame = (int) $game->id === (int) $play->game_id;
        $savedTeamResult = $sameGame ? $play->team_result : null;
        $usesTeamResult = $game->usesTeamResult() || $savedTeamResult !== null;
        $teamResult = array_key_exists('team_result', $validated)
            ? $validated['team_result']
            : $savedTeamResult;

        if ($teamResult !== null && ! $usesTeamResult) {
            throw ValidationException::withMessages([
                'team_result' => 'El resultado del equipo solo se aplica a partidas cooperativas.',
            ]);
        }

        if ($usesTeamResult && ! empty($validated['winner_player_ids'])) {
            throw ValidationException::withMessages([
                'winner_player_ids' => 'En las partidas cooperativas se registra el resultado del equipo.',
            ]);
        }

        // Si se borra un resultado de equipo, no recuperar marcas individuales
        // antiguas. Sin resultado de equipo se respeta el historial del cliente.
        $winnerIds = [];
        if (array_key_exists('winner_player_ids', $validated)) {
            $winnerIds = array_map('intval', $validated['winner_player_ids']);
        } elseif ($play->team_result === null) {
            $winnerIds = $play->players()
                ->wherePivot('is_winner', true)
                ->pluck('players.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $selectedIds = array_map('intval', $validated['player_ids']);
        $validWinnerIds = array_values(array_intersect(
            $winnerIds,
            $selectedIds
        ));

        if (
            array_key_exists('winner_player_ids', $validated)
            && count($validWinnerIds) !== count($winnerIds)
        ) {
            throw ValidationException::withMessages([
                'winner_player_ids' => 'Solo puedes marcar como ganadores a los participantes.',
            ]);
        }

        // Conservar los registros antiguos si solo se cambian las notas o los jugadores.
        $winnerIds = $teamResult !== null || ($usesTeamResult && ! $sameGame)
            ? []
            : $validWinnerIds;
        $gameReturn = $this->editGameReturn($request, $play);

        DB::transaction(
            function () use (
                $play,
                $game,
                $expansionId,
                $validated,
                $winnerIds,
                $teamResult,
                $meetupId,
                $userId
            ) {
                // Una quedada nueva se vuelve a leer bloqueada, como al registrar.
                if ($meetupId !== null && $meetupId !== (int) $play->meetup_id && ! Meetup::query()
                    ->whereKey($meetupId)
                    ->where('created_by', $userId)
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'meetup_id' => 'La quedada seleccionada no está disponible.',
                    ]);
                }

                if (isset($validated['play_version'])) {
                    $current = Play::query()->whereKey($play->id)->where('created_by', $userId)
                        ->lockForUpdate()->firstOrFail();
                    $current->setRelation('players', $current->players()->lockForUpdate()->get());

                    if (! hash_equals($this->editVersion($current), $validated['play_version'])) {
                        throw ValidationException::withMessages([
                            'play_version' => 'La partida ha cambiado desde que abriste la ficha. Revisa la versión actual antes de guardar.',
                        ]);
                    }
                }

                $play->update([
                    'meetup_id' => $meetupId,

                    'game_id' => $game->id,

                    'expansion_id' => $expansionId,

                    'played_at' => $validated['played_at'],

                    'notes' => $validated['notes'] ?? null,

                    'team_result' => $teamResult,
                ]);

                $play
                    ->players()
                    ->sync(
                        $this->playerWinnerSync(
                            $validated['player_ids'],
                            $winnerIds
                        )
                    );
            }
        );

        $pollReturn = $this->editPollReturn($request, $play);

        return redirect()
            ->to($pollReturn['url'] ?? $gameReturn ?? route('plays.index'))
            ->with('success', 'Partida actualizada correctamente.');
    }

    /*
    |--------------------------------------------------------------------------
    | ELIMINAR PARTIDA
    |--------------------------------------------------------------------------
    */

    public function destroy(
        Request $request,
        Play $play
    ): RedirectResponse {
        abort_unless(
            $play->created_by ===
                $request->user()->id,
            403
        );

        DB::transaction(
            function () use ($play) {
                $play
                    ->players()
                    ->detach();

                $play->delete();
            }
        );

        return redirect()
            ->route('plays.index')
            ->with(
                'success',
                'Partida eliminada correctamente.'
            );
    }
}
