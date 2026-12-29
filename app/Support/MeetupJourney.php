<?php

namespace App\Support;

use App\Http\Controllers\GuestAccountController;
use App\Http\Controllers\Settings\AccountPushController;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Poll;
use App\Models\PollParticipant;
use App\Models\User;
use App\Services\GroupStatisticsService;
use App\Services\GuestPushSender;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Recorrido completo de una sesión desde un único enlace personal:
 * asistencia → votación → resultado → partida.
 *
 * Las fases no se guardan: se deducen del estado real de la sesión, de sus
 * votaciones (una por turno de juego, con su posible desempate) y de las
 * partidas registradas. Así el organizador solo tiene que seguir usando la
 * aplicación como siempre y el enlace del invitado avanza solo.
 *
 * @phpstan-type Phase 'attendance'|'voting'|'result'|'play'
 * @phpstan-type StepStatus 'current'|'done'|'locked'|'skipped'
 * @phpstan-type SlotState 'pending'|'voting'|'result'|'played'|'skipped'
 * @phpstan-type Slot array{
 *     slot: 1|2,
 *     state: SlotState,
 *     poll: Poll|null,
 *     original: Poll|null,
 *     participant: PollParticipant|null
 * }
 */
final class MeetupJourney
{
    /** @var array<int, array{winner: string|null, tied_games: list<string>}> Resultado de cada turno, con un solo recuento. */
    private array $outcomes = [];

    /** @var list<Phase> */
    public const PHASES = ['attendance', 'voting', 'result', 'play'];

    /** Días tras la sesión en que aún se recuerda registrar lo jugado (como en Inicio). */
    public const REGISTRATION_WINDOW_DAYS = 7;

    /** Nombres de fase legibles en la URL compartida. */
    private const QUERY_NAMES = [
        'attendance' => 'asistencia',
        'voting' => 'votacion',
        'result' => 'resultado',
        'play' => 'partida',
    ];

    private const LABELS = [
        'attendance' => 'Asistencia',
        'voting' => 'Votación',
        'result' => 'Resultado',
        'play' => 'Partida',
    ];

    /**
     * @param  list<Slot>  $slots
     * @param  array<Phase, StepStatus>  $statuses
     * @param  Phase  $phase
     * @param  Phase  $current
     * @param  1|2  $slot
     * @param  EloquentCollection<int, Play>  $plays
     */
    private function __construct(
        public readonly Meetup $meetup,
        public readonly ?MeetupInvitation $guest,
        public readonly array $slots,
        public readonly array $statuses,
        public readonly string $phase,
        public readonly string $current,
        public readonly int $slot,
        public readonly EloquentCollection $plays,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Construcción
    |--------------------------------------------------------------------------
    */

    public static function forGuest(
        Meetup $meetup,
        MeetupInvitation $guest,
        mixed $requestedPhase = null,
        mixed $requestedSlot = null
    ): self {
        return self::build($meetup, $guest, $requestedPhase, $requestedSlot);
    }

    public static function forOrganizer(Meetup $meetup, mixed $requestedSlot = null): self
    {
        return self::build($meetup, null, null, $requestedSlot);
    }

    private static function build(
        Meetup $meetup,
        ?MeetupInvitation $guest,
        mixed $requestedPhase,
        mixed $requestedSlot
    ): self {
        $slotNumbers = self::slotNumbers($meetup);
        // Tras cancelar, las votaciones se gestionan por separado. El enlace
        // personal solo muestra la cancelación, aunque haya un turno abierto.
        $cancelled = $meetup->status === 'cancelled';
        $polls = $cancelled || $meetup->skip_voting ? collect() : self::slotPolls($meetup);
        $plays = self::plays($meetup, $polls);
        $playedPollIds = $plays->pluck('poll_id')->filter()->map(fn ($id) => (int) $id)->values()->all();

        $slots = array_map(
            fn (int $slot) => self::slotState($meetup, $slot, $polls->get($slot), $guest, $playedPollIds, $plays),
            $slotNumbers
        );

        $statuses = self::statuses($meetup, $slots);
        $current = self::currentPhase($statuses);

        // Quien aún no ha respondido puede apuntarse mientras las
        // confirmaciones sigan abiertas, aunque la votación ya esté en marcha:
        // para él la asistencia sigue pendiente y no se marca como hecha.
        $mustRespond = $guest !== null
            && $guest->responded_at === null
            && ! $cancelled
            && $meetup->acceptsResponses()
            && ! in_array('played', array_column($slots, 'state'), true);
        if ($mustRespond) {
            $statuses['attendance'] = 'current';
        }

        // Por defecto se abre lo que el invitado tiene pendiente: una votación
        // abierta en la que participa va antes que el resultado de otro turno,
        // y confirmar la asistencia va antes que esperar a una votación ajena.
        $pendingVote = array_filter($slots, fn (array $slot) => $slot['state'] === 'voting' && $slot['participant'] !== null);
        $default = match (true) {
            $pendingVote !== [] => 'voting',
            $mustRespond => 'attendance',
            default => $current,
        };

        $phase = self::phaseFromQuery($requestedPhase);
        if ($phase === null || in_array($statuses[$phase], ['locked', 'skipped'], true)) {
            $phase = $default;
        }

        // Si hay dos votaciones abiertas, entrar en la que aún le falta votar
        // (o, si ya votó en las dos, en la primera). Un turno elegido
        // expresamente en el enlace conserva la prioridad.
        if ($phase === 'voting' && $requestedSlot === null && $pendingVote !== []) {
            $unvoted = array_filter($pendingVote, fn (array $slot) => self::missingVote($slot));
            $requestedSlot = array_values($unvoted ?: $pendingVote)[0]['slot'];
        }

        $slot = self::selectSlot($slots, $phase, $requestedSlot);

        return new self($meetup, $guest, $slots, $statuses, $phase, $current, $slot, $plays);
    }

    /** @return list<1|2> */
    public static function slotNumbers(Meetup $meetup): array
    {
        return $meetup->has_second_game ? [1, 2] : [1];
    }

    /**
     * Votación principal de cada turno, creada por el organizador.
     *
     * @return Collection<int, Poll>
     */
    private static function slotPolls(Meetup $meetup): Collection
    {
        return Poll::query()
            ->where('meetup_id', $meetup->id)
            ->where('created_by', $meetup->created_by)
            ->whereIn('meetup_slot', self::slotNumbers($meetup))
            ->with('tieBreakPoll')
            ->get()
            ->keyBy(fn (Poll $poll) => (int) $poll->meetup_slot);
    }

    /**
     * Partidas registradas desde las votaciones de la sesión. Si la sesión
     * no tiene votación, las registradas para ella (no basta la fecha: dos
     * sesiones el mismo día se mezclarían).
     *
     * @param  Collection<int, Poll>  $polls
     * @return EloquentCollection<int, Play>
     */
    private static function plays(Meetup $meetup, Collection $polls): EloquentCollection
    {
        if ($meetup->status === 'cancelled') {
            return new EloquentCollection;
        }

        $query = Play::query()->where('created_by', $meetup->created_by);

        if ($meetup->skip_voting) {
            $query->whereNull('poll_id')->where('meetup_id', $meetup->id);
        } else {
            $pollIds = $polls
                ->flatMap(fn (Poll $poll) => array_filter([$poll->id, $poll->tieBreakPoll?->id]))
                ->values()
                ->all();

            if ($pollIds === []) {
                return new EloquentCollection;
            }

            $query->whereIn('poll_id', $pollIds);
        }

        return $query->orderBy('id')->get();
    }

    /**
     * @param  1|2  $slot
     * @param  array<int, int>  $playedPollIds
     * @param  EloquentCollection<int, Play>  $plays
     * @return Slot
     */
    private static function slotState(
        Meetup $meetup,
        int $slot,
        ?Poll $poll,
        ?MeetupInvitation $guest,
        array $playedPollIds,
        EloquentCollection $plays
    ): array {
        $empty = ['slot' => $slot, 'poll' => null, 'original' => null, 'participant' => null];

        if ($meetup->skip_voting) {
            return [...$empty, 'state' => $plays->isNotEmpty() ? 'played' : 'skipped'];
        }

        if ($poll === null || ! in_array($poll->status, ['open', 'closed'], true)) {
            return [...$empty, 'state' => 'pending'];
        }

        $round = $poll->tieBreakPoll;
        $display = $poll->status === 'closed' && $round?->status === 'open' ? $round : $poll;

        $state = match (true) {
            $display->status === 'open' => 'voting',
            in_array((int) $poll->id, $playedPollIds, true)
                || ($round !== null && in_array((int) $round->id, $playedPollIds, true)) => 'played',
            default => 'result',
        };

        return [
            'slot' => $slot,
            'state' => $state,
            'poll' => $display,
            'original' => $poll,
            'participant' => self::participantFor($display, $guest),
        ];
    }

    /**
     * El invitado participa en esta votación abierta y aún no ha completado su voto.
     *
     * @param  Slot  $slot
     */
    private static function missingVote(array $slot): bool
    {
        $poll = $slot['poll'];
        $participant = $slot['participant'];

        if ($slot['state'] !== 'voting' || $poll === null || $participant === null) {
            return false;
        }

        $required = $poll->requiredVoteCount($poll->candidates()->count());

        return ! $poll->participants()
            ->whereKey($participant->id)
            ->withCompletedVote($required)
            ->exists();
    }

    private static function participantFor(Poll $poll, ?MeetupInvitation $guest): ?PollParticipant
    {
        if ($guest?->player_id === null) {
            return null;
        }

        return $poll->participants()
            ->where('player_id', $guest->player_id)
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  list<Slot>  $slots
     * @return array<Phase, StepStatus>
     */
    private static function statuses(Meetup $meetup, array $slots): array
    {
        $states = array_column($slots, 'state');
        $has = fn (string $state) => in_array($state, $states, true);

        if ($meetup->status === 'cancelled') {
            return ['attendance' => 'current', 'voting' => 'locked', 'result' => 'locked', 'play' => 'locked'];
        }

        $attendanceOpen = $meetup->acceptsResponses()
            && ! $has('voting') && ! $has('result') && ! $has('played');

        if ($meetup->skip_voting) {
            return [
                'attendance' => $attendanceOpen ? 'current' : 'done',
                'voting' => 'skipped',
                'result' => 'skipped',
                'play' => $has('played') ? 'done' : 'locked',
            ];
        }

        return [
            'attendance' => $attendanceOpen ? 'current' : 'done',
            'voting' => match (true) {
                $has('voting') => 'current',
                $has('result') || $has('played') => 'done',
                default => 'locked',
            },
            'result' => match (true) {
                $has('result') => 'current',
                $has('played') => 'done',
                default => 'locked',
            },
            'play' => $has('played') ? 'done' : 'locked',
        ];
    }

    /**
     * Fase más avanzada a la que ha llegado la sesión.
     *
     * @param  array<Phase, StepStatus>  $statuses
     * @return Phase
     */
    private static function currentPhase(array $statuses): string
    {
        foreach (array_reverse(self::PHASES) as $phase) {
            if (in_array($statuses[$phase], ['current', 'done'], true)) {
                return $phase;
            }
        }

        return 'attendance';
    }

    /** @return Phase|null */
    private static function phaseFromQuery(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $phase = array_search($value, self::QUERY_NAMES, true);

        return is_string($phase) ? $phase : null;
    }

    /**
     * @param  list<Slot>  $slots
     * @param  Phase  $phase
     * @return 1|2
     */
    private static function selectSlot(array $slots, string $phase, mixed $requested): int
    {
        $numbers = array_column($slots, 'slot');
        $requested = is_numeric($requested) ? (int) $requested : null;

        if ($requested !== null && in_array($requested, $numbers, true)) {
            return $requested;
        }

        $wanted = match ($phase) {
            'voting' => ['voting', 'result', 'played'],
            'result' => ['result', 'played'],
            'play' => ['played'],
            default => [],
        };

        foreach ($wanted as $state) {
            foreach ($slots as $slot) {
                if ($slot['state'] === $state) {
                    return $slot['slot'];
                }
            }
        }

        return $numbers[0];
    }

    /*
    |--------------------------------------------------------------------------
    | Consulta
    |--------------------------------------------------------------------------
    */

    private function resultTied(): bool
    {
        return $this->slotTied($this->selectedSlot());
    }

    /** @param  Slot  $slot */
    private function slotTied(array $slot): bool
    {
        if ($slot['state'] !== 'result' || $slot['original'] === null) {
            return false;
        }

        return $this->slotOutcome($slot)['tied_games'] !== [];
    }

    /**
     * Ganador o empate de un turno con resultado.
     *
     * @param  Slot  $slot
     * @return array{winner: string|null, tied_games: list<string>}
     */
    private function slotOutcome(array $slot): array
    {
        if ($slot['state'] !== 'result' || $slot['original'] === null) {
            return ['winner' => null, 'tied_games' => []];
        }

        return $this->outcomes[$slot['slot']] ??= PollDecision::outcome($slot['original']);
    }

    /**
     * Cada turno con su juego elegido (si ya lo hay) y si a este invitado
     * le falta votar en él.
     *
     * @return list<array{slot: int, winner: string|null, needs_vote: bool}>
     */
    public function slotSummaries(): array
    {
        return array_map(fn (array $slot) => [
            'slot' => $slot['slot'],
            'winner' => $this->slotOutcome($slot)['winner'],
            'needs_vote' => $this->guest !== null && self::missingVote($slot),
        ], $this->slots);
    }

    /**
     * Las partidas que quedan por registrar: con su votación (y juego
     * elegido, salvo empate) o sin ella si la sesión fue sin votación.
     *
     * @return list<array{slot: int, poll_id: int|null, winner: string|null, tied: bool}>
     */
    public function pendingPlaySlots(): array
    {
        $pending = [];

        foreach ($this->slots as $slot) {
            if (! in_array($slot['state'], ['result', 'skipped'], true)) {
                continue;
            }

            $outcome = $this->slotOutcome($slot);
            $pending[] = [
                'slot' => $slot['slot'],
                'poll_id' => $slot['state'] === 'result' ? $slot['original']?->id : null,
                'winner' => $outcome['winner'],
                'tied' => $outcome['tied_games'] !== [],
            ];
        }

        return $pending;
    }

    /** @return Slot */
    public function selectedSlot(): array
    {
        foreach ($this->slots as $slot) {
            if ($slot['slot'] === $this->slot) {
                return $slot;
            }
        }

        return $this->slots[0];
    }

    /**
     * Qué debe mostrar el enlace personal en la fase elegida.
     *
     * @return 'attendance'|'poll'|'results'|'waiting'|'play'
     */
    public function view(): string
    {
        if ($this->phase === 'attendance') {
            return 'attendance';
        }

        if ($this->phase === 'play') {
            return 'play';
        }

        $slot = $this->selectedSlot();

        if ($slot['poll'] === null || $slot['state'] === 'pending') {
            return 'waiting';
        }

        if ($slot['participant'] !== null) {
            return 'poll';
        }

        // Quien no participa (por ejemplo, porque no venía) puede consultar el
        // resultado final, pero no la votación mientras sigue abierta.
        return $slot['original']?->status === 'closed' && $slot['state'] !== 'voting'
            ? 'results'
            : 'waiting';
    }

    /** ¿Le queda por votar en alguna votación abierta en la que participa? */
    public function votePending(): bool
    {
        foreach ($this->slots as $slot) {
            if ($slot['state'] === 'voting' && $slot['participant'] !== null
                && ! $slot['participant']->votes()->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Etiqueta corta de la fase para el organizador: dice en qué punto
     * está la sesión en lugar de un "Abierta" o "Cerrada" genérico.
     */
    public function phaseLabel(): ?string
    {
        if (! in_array($this->meetup->status, ['open', 'closed'], true)) {
            return null;
        }

        // Pasado el día, lo mismo que dice el listado de sesiones.
        if ($this->meetup->hasPassed()) {
            return self::pastLabel(
                inRegistrationWindow: self::inRegistrationWindow($this->meetup),
                tied: $this->tiePending(),
                playPending: $this->playPending(),
                completed: $this->completed(),
                played: $this->playedCount(),
            ) ?? 'Pasada';
        }

        $states = array_column($this->slots, 'state');
        $has = fn (string $state) => in_array($state, $states, true);

        return match (true) {
            $has('voting') => 'Votación abierta',
            $this->tiePending() => 'Empate pendiente',
            $has('result') => 'Juego elegido',
            $this->completed() => 'Completada',
            $this->statuses['attendance'] === 'current' => 'Confirmación abierta',
            $this->meetup->skip_voting => 'Pendiente de partida',
            $has('pending') => 'Preparando votación',
            // Con algo jugado y el otro turno aún sin votación.
            default => 'Partida registrada',
        };
    }

    /**
     * Estado de una sesión pasada, el mismo en su ficha y en el listado (que
     * lo calcula sin el recorrido, con MeetupPlayTally). Empates y partidas
     * por registrar solo se recuerdan la primera semana, como en Inicio;
     * después, lo que quedó a medias se dice sin pedir nada. Null: pasada
     * sin más.
     */
    public static function pastLabel(bool $inRegistrationWindow, bool $tied, bool $playPending, bool $completed, int $played): ?string
    {
        return match (true) {
            $inRegistrationWindow && $tied => 'Empate pendiente',
            $inRegistrationWindow && $playPending => 'Falta registrar partida',
            $completed => 'Completada',
            $played > 0 => 'Registro incompleto',
            default => null,
        };
    }

    /** Pasada hace una semana como mucho: aún se recuerda registrar lo jugado. */
    public static function inRegistrationWindow(Meetup $meetup): bool
    {
        return $meetup->starts_on->toDateString()
            >= now($meetup->timezone)->subDays(self::REGISTRATION_WINDOW_DAYS)->toDateString();
    }

    /** Algún turno con la votación acabada en empate y sin resolver. */
    public function tiePending(): bool
    {
        return array_filter($this->slots, fn (array $slot) => $this->slotTied($slot)) !== [];
    }

    /**
     * Turnos previstos con su partida registrada; una votación puede dar
     * varias partidas, así que no es lo mismo que contarlas. Sin votación,
     * las partidas no van ligadas a ningún turno: null.
     */
    public function resolvedSlots(): ?int
    {
        if ($this->meetup->skip_voting) {
            return null;
        }

        if (! in_array($this->meetup->status, ['open', 'closed'], true)) {
            return 0;
        }

        return count(array_filter($this->slots, fn (array $slot) => $slot['state'] === 'played'));
    }

    /**
     * ¿Está completada? Con votación, todos los turnos previstos con su
     * partida; sin votación, basta con una partida registrada (lo previsto
     * es orientativo). Es lo que la ficha llama «¡Sesión completada!», y lo
     * mismo que calcula MeetupPlayTally para el listado.
     */
    public function completed(): bool
    {
        if (! in_array($this->meetup->status, ['open', 'closed'], true) || $this->slots === []) {
            return false;
        }

        return $this->meetup->skip_voting
            ? $this->plays->isNotEmpty()
            : $this->resolvedSlots() === count($this->slots);
    }

    /** Pasada, con alguna partida registrada, pero sin completar. */
    public function recordIncomplete(): bool
    {
        return in_array($this->meetup->status, ['open', 'closed'], true)
            && $this->meetup->hasPassed()
            && $this->plays->isNotEmpty()
            && ! $this->completed();
    }

    /** Partidas registradas de verdad en la sesión (pueden no coincidir con las previstas). */
    public function playedCount(): int
    {
        return $this->plays->count();
    }

    /**
     * Qué progreso importa ahora en las listas: los votos mientras hay una
     * votación abierta; las respuestas mientras aún no hay juego (se está
     * confirmando o preparando la votación); ninguno en un borrador o una
     * sesión cancelada, con el juego elegido, un empate o la partida
     * registrada, ni pasada la sesión.
     *
     * @return 'voting'|'attendance'|null
     */
    public function progressPhase(): ?string
    {
        if (! in_array($this->meetup->status, ['open', 'closed'], true)) {
            return null;
        }

        // Pasada la sesión no hay progreso que seguir, aunque quede una
        // votación abierta (igual en Inicio que en Sesiones).
        if ($this->meetup->hasPassed()) {
            return null;
        }

        $states = array_column($this->slots, 'state');

        return match (true) {
            in_array('voting', $states, true) => 'voting',
            array_intersect($states, ['result', 'played']) !== [] => null,
            default => 'attendance',
        };
    }

    /** ¿Hay un juego elegido (o una sesión sin votación) sin partida registrada? */
    public function playPending(): bool
    {
        if (! in_array($this->meetup->status, ['open', 'closed'], true)) {
            return false;
        }

        foreach ($this->slots as $slot) {
            if (in_array($slot['state'], ['result', 'skipped'], true)) {
                return true;
            }
        }

        // Pasado el día sin que ninguna votación llegara a abrirse, con gente
        // que confirmó alguna partida (la 1.ª o, si la hay, la 2.ª; la cena
        // sola no cuenta): falta registrar lo que se jugó (pasándola a sin
        // votación). Sin confirmados, no se insiste.
        return ! $this->meetup->skip_voting
            && $this->meetup->hasPassed()
            && ! collect($this->slots)->contains(
                fn (array $slot) => in_array($slot['original']?->status, ['open', 'closed'], true)
            )
            && $this->meetup->invitations()
                ->where(fn ($query) => $query
                    ->where('first_game', 'yes')
                    ->when($this->meetup->has_second_game, fn ($query) => $query->orWhere('second_game', 'yes')))
                ->exists();
    }

    /**
     * Cuántos han votado en cada votación abierta (para el organizador).
     *
     * @return list<array{slot: int, voted: int, total: int}>
     */
    public function voteProgress(): array
    {
        $progress = [];

        foreach ($this->slots as $slot) {
            $poll = $slot['poll'];

            if ($slot['state'] !== 'voting' || $poll === null) {
                continue;
            }

            $required = $poll->requiredVoteCount($poll->candidates()->count());

            $progress[] = [
                'slot' => $slot['slot'],
                'voted' => $poll->participants()->withCompletedVote($required)->count(),
                'total' => $poll->participants()->count(),
            ];
        }

        return $progress;
    }

    /** Huella del estado: cambia cuando se desbloquea o avanza una fase. */
    public function signature(): string
    {
        return hash('sha256', json_encode([
            $this->statuses,
            // Una nueva partida manual no cambia la fase si ya había otra.
            $this->plays->modelKeys(),
            array_map(fn (array $slot) => [
                $slot['slot'],
                $slot['state'],
                $slot['poll']?->id,
                $slot['poll']?->status,
                // Un desempate puede terminar y el sorteo decidirse sin cambiar de fase.
                $slot['original']?->tieBreakPoll?->status === 'closed' ? $slot['original']->tieBreakPoll->id : null,
                $slot['original']?->tie_break_draw_winner_game_id,
            ], $this->slots),
            $this->meetup->status,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Datos de la línea de fases para la página pública.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $guest = $this->guest;

        return [
            'phase' => $this->phase,
            'current' => $this->current,
            'phase_label' => $this->phaseLabel(),
            'completed' => $this->completed(),
            'played_count' => $this->playedCount(),
            'resolved_slots' => $this->resolvedSlots(),
            'slot' => $this->slot,
            'signature' => $this->signature(),
            'status_url' => $guest ? route('meetups.public.guest.journey', self::routeParams($this->meetup, $guest), false) : null,
            'home_url' => $guest ? self::phaseUrl($this->meetup, $guest) : null,
            // Si quien mira es la cuenta de este invitado, vuelta a su Inicio.
            'account_home_url' => $guest && $guest->player_id !== null && self::viewerIsPlayer($guest->player_id)
                ? route('dashboard', [], false)
                : null,
            // Nombre del invitado para saludarle en todas las fases.
            'guest_name' => $guest?->display_name,
            // El invitado ya ha respondido a la asistencia.
            'responded' => $guest?->responded_at !== null,
            // Resultado aún sin ganador: empate pendiente de que lo resuelva el organizador.
            'tied' => $this->resultTied(),
            // La app instalada desde este enlace vuelve siempre a él.
            'app_manifest' => $guest ? MeetupPersonalLink::appManifestPath($this->meetup, $guest) : null,
            'steps' => array_map(fn (string $phase) => [
                'key' => $phase,
                'label' => self::LABELS[$phase],
                'status' => $this->statuses[$phase],
                'url' => $guest && ! in_array($this->statuses[$phase], ['locked', 'skipped'], true)
                    ? self::phaseUrl($this->meetup, $guest, $phase)
                    : null,
            ], self::PHASES),
            'games' => count($this->slots) > 1
                ? array_map(fn (array $slot) => [
                    'slot' => $slot['slot'],
                    'label' => MeetupPollSlots::name($slot['slot']),
                    'state' => $slot['state'],
                    // Votación abierta que este invitado aún no ha votado.
                    'needs_vote' => $guest !== null && self::missingVote($slot),
                    // Votación abierta en la que ya ha votado.
                    'voted' => $guest !== null && $slot['state'] === 'voting'
                        && $slot['participant'] !== null && ! self::missingVote($slot),
                    // Con resultado, el juego elegido (sin empate por resolver).
                    'winner' => $this->slotOutcome($slot)['winner'],
                    // Resultado aún sin ganador: el botón dice "Empate".
                    'tied' => $this->slotTied($slot),
                    // El organizador cambia de juego en la vista previa de su sesión.
                    'url' => $guest
                        ? self::phaseUrl($this->meetup, $guest, $this->phase, $slot['slot'])
                        : route('meetups.show', ['meetup' => $this->meetup->id, 'juego' => $slot['slot']], false),
                ], $this->slots)
                : [],
            // Invitación a crear cuenta cuando ya se ha jugado la partida.
            'account_url' => $guest && $this->statuses['play'] === 'done'
                && GuestAccountController::invitablePlayer($guest->player_id, (int) $this->meetup->created_by) !== null
                ? route('meetups.public.guest.account', self::routeParams($this->meetup, $guest), false)
                : null,
            // Tras la partida, la cuenta del amigo va directa a sus
            // estadísticas, solo si el organizador se las comparte.
            'statistics_url' => $guest && $guest->player_id !== null
                && $this->statuses['play'] === 'done'
                && self::viewerSeesGroupStatistics($guest->player_id)
                ? route('group.statistics', [], false)
                : null,
            // Notificaciones en el móvil: solo para invitados con jugador y en
            // sesiones que aún pueden avanzar. Si quien mira es la cuenta de
            // ese jugador, los avisos se gestionan desde su cuenta (Inicio y
            // Ajustes), así que no se ofrece un segundo interruptor aquí.
            'push' => $guest && $guest->player_id !== null && GuestPushSender::enabled()
                && in_array($this->meetup->status, ['open', 'closed'], true)
                && ! self::viewerIsPlayer($guest->player_id)
                ? [
                    'public_key' => GuestPushSender::publicKey(),
                    'url' => route('meetups.public.guest.push.store', self::routeParams($this->meetup, $guest), false),
                ]
                : null,
        ];
    }

    /** ¿La sesión abierta es la cuenta de este jugador? */
    private static function viewerIsPlayer(int $playerId): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && in_array($playerId, AccountPushController::ownPlayerIds($user), true);
    }

    /** ¿La sesión abierta es la cuenta de este amigo y ve las estadísticas del grupo? */
    private static function viewerSeesGroupStatistics(int $playerId): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && (int) app(GroupStatisticsService::class)->authorizedPlayer($user)?->id === $playerId;
    }

    /**
     * Partidas registradas que se muestran en la fase final.
     *
     * @return list<array<string, mixed>>
     */
    public function playsForSelectedSlot(): array
    {
        $plays = $this->plays;

        if (! $this->meetup->skip_voting) {
            $slot = $this->selectedSlot();
            $ids = array_filter([$slot['original']?->id, $slot['original']?->tieBreakPoll?->id]);
            $plays = $plays->filter(fn (Play $play) => in_array((int) $play->poll_id, array_map('intval', $ids), true));
        }

        $plays->load(['game:id,name,image_url', 'expansion:id,name', 'players:id,name,color']);

        // En una cooperativa gana o pierde el equipo: una marca individual
        // antigua no se muestra ni decide el orden, igual que en el historial.
        $wins = fn (Play $play, $player): bool => $play->team_result === null && (bool) $player->pivot->is_winner;

        return array_values($plays->map(fn (Play $play) => [
            'id' => $play->id,
            'played_at' => $play->played_at->toDateString(),
            'team_result' => $play->team_result,
            'game' => [
                'id' => $play->game->id,
                'name' => $play->game->name,
                'image_url' => $play->game->image_url,
            ],
            'expansion_name' => $play->expansion?->name,
            'players' => $play->players
                ->sortByDesc(fn ($player) => $wins($play, $player))
                ->map(fn ($player) => [
                    'name' => $player->name,
                    'color' => $player->color,
                    'is_winner' => $wins($play, $player),
                    // El propio invitado, para que se encuentre de un vistazo.
                    'is_you' => $this->guest?->player_id !== null && (int) $player->id === (int) $this->guest->player_id,
                ])
                ->values()
                ->all(),
        ])->all());
    }

    /*
    |--------------------------------------------------------------------------
    | Enlaces
    |--------------------------------------------------------------------------
    */

    /** @return array{token: string, invitation: int, credential: string} */
    public static function routeParams(Meetup $meetup, MeetupInvitation $guest): array
    {
        return [
            'token' => $meetup->public_token,
            'invitation' => $guest->id,
            'credential' => MeetupPersonalLink::credential($meetup, $guest),
        ];
    }

    /** @param  Phase|null  $phase */
    public static function phaseUrl(
        Meetup $meetup,
        MeetupInvitation $guest,
        ?string $phase = null,
        ?int $slot = null
    ): string {
        $query = array_filter([
            'fase' => $phase !== null ? self::QUERY_NAMES[$phase] : null,
            'juego' => $slot !== null && $meetup->has_second_game ? $slot : null,
        ]);

        $url = MeetupPersonalLink::url($meetup, $guest);

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    /**
     * Turno de la sesión al que pertenece una votación (o su desempate).
     *
     * @return 1|2|null
     */
    public static function slotForPoll(Meetup $meetup, Poll $poll): ?int
    {
        if ($meetup->status === 'cancelled' || $meetup->skip_voting) {
            return null;
        }

        $original = $poll->tie_break_for_poll_id !== null ? $poll->originalPoll : $poll;

        if (
            $original === null
            || (int) $original->meetup_id !== (int) $meetup->id
            || (int) $original->created_by !== (int) $meetup->created_by
            || (int) $poll->created_by !== (int) $meetup->created_by
        ) {
            return null;
        }

        $slot = (int) $original->meetup_slot;

        return in_array($slot, self::slotNumbers($meetup), true) ? $slot : null;
    }

    /**
     * Enlace personal de la sesión equivalente a un enlace de voto clásico.
     */
    public static function urlForPollParticipant(Poll $poll, PollParticipant $participant): ?string
    {
        if ($participant->player_id === null) {
            return null;
        }

        $original = $poll->tie_break_for_poll_id !== null ? $poll->originalPoll : $poll;
        $meetup = $original?->meetup;

        if ($meetup === null || $meetup->status === 'draft') {
            return null;
        }

        $slot = self::slotForPoll($meetup, $poll);
        if ($slot === null) {
            return null;
        }

        $guest = $meetup->invitations()
            ->where('player_id', $participant->player_id)
            ->orderBy('id')
            ->first();

        if ($guest === null) {
            return null;
        }

        return self::phaseUrl($meetup, $guest, $poll->status === 'closed' ? 'result' : 'voting', $slot);
    }
}
