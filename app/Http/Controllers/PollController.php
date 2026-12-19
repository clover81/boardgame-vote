<?php

namespace App\Http\Controllers;

use App\Actions\Polls\CreatePoll;
use App\Http\Requests\Polls\PollRecommendationsRequest;
use App\Http\Requests\Polls\StorePollRequest;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\MeetupGameSuggestions;
use App\Support\MeetupPollAttendance;
use App\Support\MeetupPollSlots;
use App\Support\PollCandidateCapacity;
use App\Support\PollCreatePage;
use App\Support\PollGameRecommendations;
use App\Support\PollIndexPage;
use App\Support\PollReturn;
use App\Support\PollShowPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class PollController extends Controller
{
    private const DEADLINE_TIMEZONE = 'Europe/Madrid';

    /*
    |--------------------------------------------------------------------------
    | LISTADO DE VOTACIONES
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): Response
    {
        return PollIndexPage::render($request->user(), $request);
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function create(Request $request): Response|RedirectResponse
    {
        $userId =
            $request->user()->id;

        $parentPoll = null;
        $parentPollId = $request->integer('parent_poll_id');

        $meetupSource = null;

        $sourceInput = $request->validate([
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

            $existingPoll = MeetupPollSlots::poll($meetup, $slot)->first(['id', 'status']);

            if ($existingPoll !== null) {
                if ($existingPoll->status === 'draft' && $request->query('propuestas') === '1') {
                    return redirect()->route('polls.show', [
                        'poll' => $existingPoll, 'from' => 'meetup', 'propuestas' => '1',
                    ])->withFragment('candidatos');
                }

                return redirect()->route('polls.show', $existingPoll);
            }

            $preparationError = MeetupPollSlots::preparationError($meetup, $slot);
            if ($preparationError !== null) {
                return redirect()->route('meetups.show', $meetup)
                    ->withFragment('preparar-juegos')
                    ->with('error', $preparationError);
            }

            $parentPollId = MeetupPollSlots::parent(
                $meetup,
                $slot
            )->id ?? 0;

            $meetupSource = PollCreatePage::meetupSource($meetup, $slot, $userId);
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

        return PollCreatePage::render($userId, $request, $parentPoll, $meetupSource);
    }

    /*
    |--------------------------------------------------------------------------
    | GUARDAR NUEVA VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function store(StorePollRequest $request, CreatePoll $createPoll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validated();
        $prepareSecond = ! empty($validated['create_second_game']);
        $submissionKey = $validated['submission_key'] ?? null;

        // Reenvío del mismo formulario: se vuelve a la votación ya creada.
        $existing = $submissionKey === null ? null : Poll::query()
            ->where('created_by', $userId)
            ->where('submission_key', $submissionKey)
            ->first();

        if ($existing !== null) {
            return $this->redirectCreatedPoll($existing, $prepareSecond);
        }

        $poll = $createPoll->handle($userId, $validated);

        if ($poll instanceof RedirectResponse) {
            return $poll;
        }

        return $this->redirectCreatedPoll(
            $poll,
            ! isset($validated['parent_poll_id']) && $prepareSecond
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

    public function show(Request $request, Poll $poll): Response
    {
        return PollShowPage::render($poll, $request->user());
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

            $additionError = PollCandidateCapacity::issues($current, $current->participants()->count() + 1)['message'];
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

            $meetupError = MeetupPollSlots::openingError($current, $meetup);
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

            $candidateError = PollCandidateCapacity::issues($current, $playerCount)['message'];
            if ($candidateError !== null) {
                return back()->withErrors(['poll' => $candidateError]);
            }

            $current->update(['status' => 'open']);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollOpened($current));

            return redirect()->route('polls.show', $this->pollReturnParameters($current))
                ->with('success', 'Votación abierta correctamente.');
        }, 3);
    }

    public function recommendations(PollRecommendationsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $userId = (int) $request->user()->id;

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

        $playerIds = collect((array) $validated['player_ids'])
            ->map(fn ($id) => (int) $id)
            ->values();

        return response()->json([
            'recommendations' => PollGameRecommendations::for($userId, $collectionIds, $playerIds),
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
