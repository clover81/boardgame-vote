<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Notifications\MeetupResponseReceived;
use App\Services\GuestPushSender;
use App\Services\MeetupGuestNotifier;
use App\Services\MeetupResponseService;
use App\Support\FriendInvitations;
use App\Support\MeetupCalendar;
use App\Support\MeetupGameSuggestions;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
use App\Support\MeetupPollAttendance;
use App\Support\PhoneNumber;
use App\Support\PollDecision;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type MeetupForm array{
 *     name: string, starts_on: string, first_game_time?: string|null,
 *     has_second_game: bool|0|1|'0'|'1', second_game_time?: string|null,
 *     has_dinner: bool|0|1|'0'|'1', dinner_time?: string|null, description?: string|null,
 *     response_deadline_at?: string|null, notify_by_email: bool|0|1|'0'|'1',
 *     submission_key: string, player_ids: array<array-key, int|numeric-string>
 * }
 */
class MeetupController extends Controller
{
    private const TIMEZONE = 'Europe/Madrid';

    public function index(Request $request): Response
    {
        $meetups = Meetup::query()
            ->where('created_by', $request->user()->id)
            ->withCount([
                'invitations',
                'invitations as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
            ])
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get()
            ->map(function (Meetup $meetup) {
                // Fase y votos de las que aún están en marcha; de las de la
                // última semana, solo si falta registrar la partida.
                $date = $meetup->starts_on->toDateString();
                $upcoming = $date >= now(self::TIMEZONE)->toDateString();
                $journey = in_array($meetup->status, ['open', 'closed'], true)
                    && $date >= now(self::TIMEZONE)->subDays(7)->toDateString()
                    ? MeetupJourney::forOrganizer($meetup)
                    : null;
                $phaseLabel = $upcoming
                    ? $journey?->phaseLabel()
                    : match (true) {
                        $journey?->phaseLabel() === 'Empate pendiente' => 'Empate pendiente',
                        (bool) $journey?->playPending() => 'Falta registrar partida',
                        default => null,
                    };

                return [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->toDateString(),
                    'status' => $meetup->status,
                    'accepting_responses' => $meetup->acceptsResponses(),
                    'has_second_game' => $meetup->has_second_game,
                    'has_dinner' => $meetup->has_dinner,
                    'invitations_count' => $meetup->invitations_count,
                    'responded_count' => (int) $meetup->getAttribute('responded_count'),
                    'phase_label' => $phaseLabel,
                    'vote_progress' => $upcoming ? $journey?->voteProgress() ?? [] : [],
                ];
            });

        return Inertia::render('meetups/index', [
            'meetups' => $meetups,
            // Quedadas de otros a las que le han invitado (cuenta de amigo).
            'invited' => FriendInvitations::forUser($request->user()),
            // Amigo que no organiza: ni quedadas ni jugadores propios.
            'guestOnly' => $meetups->isEmpty()
                && ! Player::query()->where('created_by', $request->user()->id)->exists(),
            'today' => now(self::TIMEZONE)->toDateString(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('meetups/create', [
            'players' => Player::query()
                ->where('created_by', $request->user()->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'color']),
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $userId = $request->user()->id;

        [$validated, $deadline] = $this->validatedForm($request);

        $findExisting = fn () => Meetup::query()
            ->where('created_by', $userId)
            ->where('submission_key', $validated['submission_key'])
            ->first();

        $meetup = $findExisting();

        if (! $meetup) {
            try {
                $meetup = DB::transaction(function () use (
                    $validated,
                    $userId,
                    $deadline
                ) {
                    $players = Player::query()
                        ->where('created_by', $userId)
                        ->where('is_active', true)
                        ->whereIn('id', $validated['player_ids'])
                        ->lockForUpdate()
                        ->get();

                    if ($players->count() !== count($validated['player_ids'])) {
                        throw ValidationException::withMessages([
                            'player_ids' => 'Revisa los jugadores seleccionados.',
                        ]);
                    }

                    $meetup = Meetup::create([
                        'created_by' => $userId,
                        'name' => $validated['name'],
                        'starts_on' => $validated['starts_on'],
                        'timezone' => self::TIMEZONE,
                        'first_game_time' => $validated['first_game_time'] ?? null,
                        'has_second_game' => $validated['has_second_game'],
                        'second_game_time' => $validated['second_game_time'] ?? null,
                        'has_dinner' => $validated['has_dinner'],
                        'dinner_time' => $validated['dinner_time'] ?? null,
                        'description' => $validated['description'] ?? null,
                        'response_deadline_at' => $deadline,
                        'notify_by_email' => $validated['notify_by_email'],
                        'submission_key' => $validated['submission_key'],
                    ]);

                    $meetup->invitations()->createMany(
                        $players->map(fn (Player $player) => [
                            'player_id' => $player->id,
                            'display_name' => $player->name,
                            'color' => $player->color,
                        ])->all()
                    );

                    return $meetup;
                });
            } catch (UniqueConstraintViolationException $exception) {
                $meetup = $findExisting();

                if (! $meetup) {
                    throw $exception;
                }
            }
        }

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('success', 'Quedada guardada correctamente.');
    }

    public function show(Request $request, Meetup $meetup): Response
    {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        $invitations = $meetup->invitations()
            ->orderBy('display_name')
            ->get();

        $availablePlayerIds = Player::query()
            ->where('created_by', $request->user()->id)
            ->where('is_active', true)
            ->whereIn('id', $invitations->pluck('player_id')->filter()->all())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Contacto privado de cada invitado (solo lo ve el organizador):
        // teléfono para abrir su chat y si recibe los avisos por correo.
        $contacts = Player::query()
            ->where('created_by', $request->user()->id)
            ->whereIn('id', $invitations->pluck('player_id')->filter()->all())
            ->get(['id', 'created_by', 'contact_email', 'contact_phone', 'email_unsubscribed_at'])
            ->keyBy('id');

        // Con notificaciones en algún móvil: de sus enlaces o de su cuenta.
        $playersWithPush = GuestPushSender::enabled() ? GuestPushSender::playersWithDevices($contacts->keys()) : [];

        // Cuenta en Clover de cada jugador: ya la tiene, invitación pendiente o nada.
        $playerIds = $contacts->keys()->all();
        $linkedPlayerIds = User::query()->whereIn('profile_player_id', $playerIds)
            ->pluck('profile_player_id')->map(fn ($id) => (int) $id)->all();
        $pendingAccountInvites = DB::table('player_account_invitations')
            ->whereIn('player_id', $playerIds)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->get(['player_id', 'token_hash', 'email'])
            ->keyBy('player_id');
        $selfPlayerId = (int) $request->user()->self_player_id;
        $accountStatus = fn (?int $playerId): ?string => match (true) {
            $playerId === null || ! $contacts->has($playerId) => null,
            $playerId === $selfPlayerId => 'self',
            in_array($playerId, $linkedPlayerIds, true) => 'linked',
            $pendingAccountInvites->has($playerId) => 'pending',
            default => 'none',
        };

        $accountInvite = $request->session()->get('meetup_account_invitation');
        $pendingInvite = is_array($accountInvite) && ($accountInvite['meetup_id'] ?? null) === $meetup->id
            ? $pendingAccountInvites->get((int) ($accountInvite['player_id'] ?? 0))
            : null;
        $accountInvite = $pendingInvite !== null
            && is_string($accountInvite['token'] ?? null)
            && preg_match('/\A[a-f0-9]{64}\z/', $accountInvite['token']) === 1
            && hash_equals($pendingInvite->token_hash, hash('sha256', $accountInvite['token']))
                ? [
                    'invitation_id' => (int) $accountInvite['invitation_id'],
                    'url' => url('/join/'.$accountInvite['token']),
                    'email' => $pendingInvite->email,
                ]
                : null;

        $availableInvitations = $invitations->filter(fn ($guest) => in_array($guest->player_id, $availablePlayerIds, true)
        );

        $recovery = $request->session()->get('meetup_recovery');

        if (
            ! is_array($recovery)
            || ($recovery['meetup_id'] ?? null) !== $meetup->id
        ) {
            $recovery = null;
        }

        if ($recovery !== null) {
            $recoveryGuest = $invitations->firstWhere('id', $recovery['invitation_id'] ?? null);
            if (! $recoveryGuest
                || ! in_array($meetup->status, ['open', 'closed'], true)
                || ($recovery['url'] ?? null) !== MeetupPersonalLink::url($meetup, $recoveryGuest)) {
                $recovery = null;
            }
        }

        $canEdit = $this->canEdit($meetup);

        return Inertia::render('meetups/show', [
            'accountInvite' => $accountInvite,
            'recoveryLink' => $recovery
                ? [
                    'invitation_id' => $recovery['invitation_id'],
                    'url' => $recovery['url'],
                ]
                : null,
            'meetup' => [
                'id' => $meetup->id,
                'name' => $meetup->name,
                'starts_on' => $meetup->starts_on->toDateString(),
                'first_game_time' => $meetup->first_game_time,
                'has_second_game' => $meetup->has_second_game,
                'second_game_time' => $meetup->second_game_time,
                'has_dinner' => $meetup->has_dinner,
                'dinner_time' => $meetup->dinner_time,
                'description' => $meetup->description,
                'status' => $meetup->status,
                'notify_by_email' => $meetup->notify_by_email,
                'mail_notifications_available' => MeetupResponseReceived::enabled(),
                'response_push_available' => GuestPushSender::userHasDevices((int) $request->user()->id),
                'accepting_responses' => $meetup->acceptsResponses(),
                'attendance_updated' => $request->session()->get('meetup_attendance_updated') === $meetup->id,
                'opening_issue' => in_array($meetup->status, ['draft', 'closed'], true)
                    ? $meetup->openingIssue($invitations->isNotEmpty())
                    : null,
                'can_edit' => $canEdit,
                // Pasado el día ya no se edita, pero sí se puede pasar a sin
                // votación para registrar lo que se jugó.
                'can_change_voting_mode' => $meetup->status !== 'cancelled',
                'skip_voting' => $meetup->skip_voting,
                // Pasado el día ya no se preparan ni abren votaciones.
                'has_passed' => $meetup->hasPassed(),
                // Con partidas sin votación ya registradas no se vuelve a la votación.
                'has_manual_plays' => $meetup->skip_voting
                    && Play::query()->where('meetup_id', $meetup->id)->exists(),
                // Para desvincularlas sin borrarlas desde su edición.
                'manual_plays' => $meetup->skip_voting
                    ? Play::query()
                        ->where('meetup_id', $meetup->id)
                        ->where('created_by', $meetup->created_by)
                        ->with('game:id,name')
                        ->orderBy('id')
                        ->get(['id', 'game_id'])
                        ->map(fn (Play $play) => ['id' => $play->id, 'game' => $play->game->name])
                        ->all()
                    : [],
                'google_calendar_url' => $canEdit ? MeetupCalendar::googleUrl($meetup) : null,
                'response_deadline' => $meetup->response_deadline_at
                    ?->setTimezone($meetup->timezone)
                    ->format('d/m/Y H:i'),
                'attendance_reminder_sent' => $meetup->attendance_reminder_sent_at !== null,
                'guest_notifications_available' => MeetupPhaseChanged::enabled() || GuestPushSender::enabled(),
            ],
            // Fases que ven los invitados en su enlace personal.
            'journey' => fn () => in_array($meetup->status, ['open', 'closed', 'cancelled'], true)
                ? MeetupJourney::forOrganizer($meetup, $request->query('juego'))->toArray() : null,
            'gameProposals' => fn () => in_array($meetup->status, ['open', 'closed'], true)
                ? MeetupGameSuggestions::overview($meetup) : [],
            'meetupPolls' => Poll::query()
                ->where('created_by', $request->user()->id)
                ->where('meetup_id', $meetup->id)
                ->orderBy('meetup_slot')
                ->select(['id', 'created_by', 'name', 'status', 'meetup_slot', 'tie_break_for_poll_id', 'tie_break_draw_winner_game_id', 'single_choice', 'ranking_slots', 'scoring_version'])
                ->with('participants:id,poll_id,player_id,display_name')
                ->get()
                ->map(function (Poll $poll) use ($availableInvitations) {
                    $outcome = PollDecision::outcome($poll);
                    $plays = PollDecision::playSummaries($poll);

                    return [
                        ...$poll->only(['id', 'name', 'status', 'meetup_slot']),
                        'has_registered_play' => $plays !== [],
                        'is_tied' => $outcome['tied_games'] !== [],
                        ...$outcome,
                        'plays' => $plays,
                        'participants_count' => $poll->participants->count(),
                        // Mientras está abierta, cuántos han votado ya del todo.
                        'voted_count' => $poll->status === 'open'
                            ? $poll->participants()->withCompletedVote($poll->requiredVoteCount($poll->candidates()->count()))->count()
                            : null,
                        ...Arr::except(MeetupPollAttendance::differences($poll, $availableInvitations), 'missing_invitations'),
                    ];
                }),

            'invitations' => $invitations->map(
                fn ($invitation) => [...$invitation->only([
                    'id',
                    'player_id',
                    'display_name',
                    'color',
                    'first_game',
                    'second_game',
                    'dinner',
                    'comment',
                    'responded_at',
                ]), 'personal_url' => in_array($meetup->status, ['open', 'closed'], true)
                    ? MeetupPersonalLink::url($meetup, $invitation)
                    : null,
                    'share_url' => in_array($meetup->status, ['open', 'closed'], true)
                        ? MeetupPersonalLink::shortUrl($meetup, $invitation)
                        : null,
                    'response_version' => MeetupResponseService::responseVersion($meetup, $invitation),
                    'whatsapp_phone' => PhoneNumber::forWhatsApp($contacts->get($invitation->player_id)?->contact_phone),
                    'email_alerts' => $contacts->get($invitation->player_id)?->notifiableEmail() !== null,
                    'push_alerts' => in_array((int) $invitation->player_id, $playersWithPush, true),
                    'account_status' => $accountStatus($invitation->player_id === null ? null : (int) $invitation->player_id),
                    'can_invite_account' => filled($contacts->get($invitation->player_id)?->contact_email),
                    'available_for_poll' => in_array(
                        $invitation->player_id,
                        $availablePlayerIds,
                        true
                    )]
            ),
        ]);
    }

    /**
     * @return array{MeetupForm, CarbonImmutable|null}
     */
    private function validatedForm(
        Request $request,
        ?Meetup $meetup = null
    ): array {
        $userId = $request->user()->id;

        $existingIds = $meetup
            ? $meetup->invitations()
                ->whereNotNull('player_id')
                ->pluck('player_id')
                ->all()
            : [];

        $previousDeadline = $meetup?->response_deadline_at
            ?->setTimezone(self::TIMEZONE)
            ->format('Y-m-d\TH:i');

        /** @var MeetupForm $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starts_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.now(self::TIMEZONE)->toDateString(),
            ],
            'first_game_time' => ['nullable', 'date_format:H:i'],
            'has_second_game' => ['required', 'boolean'],
            'second_game_time' => [
                Rule::excludeIf(! $request->boolean('has_second_game')),
                'nullable',
                'date_format:H:i',
            ],
            'has_dinner' => ['required', 'boolean'],
            'dinner_time' => [
                Rule::excludeIf(! $request->boolean('has_dinner')),
                'nullable',
                'date_format:H:i',
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'response_deadline_at' => [
                'nullable',
                'date_format:Y-m-d\TH:i',
            ],
            'notify_by_email' => ['required', 'boolean'],
            'submission_key' => ['required', 'uuid'],
            'player_ids' => ['required', 'array', 'min:1', 'max:100'],
            'player_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('players', 'id')->where(
                    fn ($query) => $query
                        ->where('created_by', $userId)
                        ->where(fn ($players) => $players
                            ->where('is_active', true)
                            ->orWhereIn('id', $existingIds)
                        )
                ),
            ],
        ]);

        // El formulario trabaja en hora española y la BD en UTC.
        $deadline = null;

        if (! empty($validated['response_deadline_at'])) {
            $deadline = CarbonImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $validated['response_deadline_at'],
                self::TIMEZONE
            );

            if (
                $deadline->format('Y-m-d\TH:i')
                    !== $validated['response_deadline_at']
                || (
                    $deadline->lessThanOrEqualTo(now())
                    && $validated['response_deadline_at'] !== $previousDeadline
                )
                || $deadline->toDateString() > $validated['starts_on']
            ) {
                throw ValidationException::withMessages([
                    'response_deadline_at' => 'El plazo debe ser futuro y no posterior al día de la quedada.',
                ]);
            }

            $deadline = $deadline->utc();
        }

        return [$validated, $deadline];
    }

    /**
     * @param  array<int, int>  $playerIds
     * @return array{
     *     name: string, starts_on: string, first_game_time: string, has_second_game: bool, second_game_time: string,
     *     has_dinner: bool, dinner_time: string, description: string, response_deadline_at: string,
     *     notify_by_email: bool, player_ids: array<int, int>
     * }
     */
    private function formDefaults(
        Meetup $meetup,
        array $playerIds,
        bool $duplicate = false
    ): array {
        return [
            'name' => $meetup->name,
            'starts_on' => $duplicate
                ? now(self::TIMEZONE)->toDateString()
                : $meetup->starts_on->toDateString(),
            'first_game_time' => substr($meetup->first_game_time ?? '', 0, 5),
            'has_second_game' => $meetup->has_second_game,
            'second_game_time' => substr($meetup->second_game_time ?? '', 0, 5),
            'has_dinner' => $meetup->has_dinner,
            'dinner_time' => substr($meetup->dinner_time ?? '', 0, 5),
            'description' => $meetup->description ?? '',
            'response_deadline_at' => $duplicate
                ? ''
                : ($meetup->response_deadline_at
                    ?->setTimezone(self::TIMEZONE)
                    ->format('Y-m-d\TH:i') ?? ''),
            'notify_by_email' => $meetup->notify_by_email,
            'player_ids' => $playerIds,
        ];
    }

    private function canEdit(Meetup $meetup): bool
    {
        return $meetup->status !== 'cancelled'
            && $meetup->starts_on->toDateString()
                >= now(self::TIMEZONE)->toDateString();
    }

    private function activitiesLocked(Meetup $meetup): bool
    {
        return $meetup->status !== 'draft'
            || $meetup->invitations()
                ->whereNotNull('responded_at')
                ->exists()
            || Poll::query()
                ->where('meetup_id', $meetup->id)
                ->exists();
    }

    public function edit(
        Request $request,
        Meetup $meetup
    ): Response {
        abort_unless(
            $meetup->created_by === $request->user()->id
            && $this->canEdit($meetup),
            403
        );

        $invitations = $meetup->invitations()->get();

        $playerIds = $invitations
            ->whereNotNull('player_id')
            ->pluck('player_id')
            ->values()
            ->all();

        $protectedPlayerIds = $invitations
            ->whereNotNull('player_id')
            ->whereNotNull('responded_at')
            ->pluck('player_id')
            ->values()
            ->all();

        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhereIn('id', $playerIds)
            )
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return Inertia::render('meetups/create', [
            'players' => $players,
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
            'initial' => $this->formDefaults($meetup, $playerIds),
            'editingId' => $meetup->id,
            'lockedActivities' => $this->activitiesLocked($meetup),
            'protectedPlayerIds' => $protectedPlayerIds,
            'hasResponses' => $invitations->contains(
                fn ($guest) => $guest->hasResponded()
            ),
        ]);
    }

    public function duplicate(
        Request $request,
        Meetup $meetup
    ): Response {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        $playerIds = $meetup->invitations()
            ->whereIn('player_id', $players->pluck('id')->all())
            ->pluck('player_id')
            ->all();

        return Inertia::render('meetups/create', [
            'players' => $players,
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
            'initial' => $this->formDefaults($meetup, $playerIds, true),
            'duplicating' => true,
            'duplicatingFromId' => $meetup->id,
        ]);
    }

    public function update(
        Request $request,
        Meetup $meetup
    ): RedirectResponse {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        DB::transaction(function () use ($request, $meetup) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($this->canEdit($locked), 403);

            [$validated, $deadline] = $this->validatedForm(
                $request,
                $locked
            );

            if (
                $this->activitiesLocked($locked)
                && (
                    $locked->has_second_game !== (bool) $validated['has_second_game']
                    || $locked->has_dinner !== (bool) $validated['has_dinner']
                )
            ) {
                throw ValidationException::withMessages([
                    'has_second_game' => 'No se pueden cambiar las actividades de una quedada con confirmaciones abiertas o respuestas registradas.',
                ]);
            }

            $scheduleChanged = $locked->starts_on->toDateString() !== $validated['starts_on'];

            foreach (['first_game_time', 'second_game_time', 'dinner_time'] as $field) {
                $before = substr($locked->{$field} ?? '', 0, 5);
                $after = $validated[$field] ?? '';
                $scheduleChanged = $scheduleChanged || $before !== $after;
            }

            if (
                $scheduleChanged
                && $locked->invitations()->whereNotNull('responded_at')->exists()
            ) {
                $request->validate([
                    'confirm_schedule_change' => ['accepted'],
                ], [
                    'confirm_schedule_change.accepted' => 'Confirma que avisarás a tus invitados del cambio de fecha u horario.',
                ]);
            }

            $selectedIds = array_map('intval', $validated['player_ids']);

            $existing = $locked->invitations()
                ->lockForUpdate()
                ->get();

            $existingIds = $existing
                ->whereNotNull('player_id')
                ->pluck('player_id')
                ->all();

            $removed = $existing->filter(fn ($guest) => $guest->player_id !== null
                && ! in_array($guest->player_id, $selectedIds, true)
            );

            if ($removed->contains(fn ($guest) => $guest->hasResponded())) {
                throw ValidationException::withMessages([
                    'player_ids' => 'No puedes retirar invitados que ya han respondido.',
                ]);
            }

            $players = Player::query()
                ->where('created_by', $request->user()->id)
                ->whereIn('id', $selectedIds)
                ->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->orWhereIn('id', $existingIds)
                )
                ->lockForUpdate()
                ->get();

            if ($players->count() !== count($selectedIds)) {
                throw ValidationException::withMessages([
                    'player_ids' => 'Revisa los jugadores seleccionados.',
                ]);
            }

            $locked->update([
                'name' => $validated['name'],
                'starts_on' => $validated['starts_on'],
                'first_game_time' => $validated['first_game_time'] ?? null,
                'has_second_game' => $validated['has_second_game'],
                'second_game_time' => $validated['second_game_time'] ?? null,
                'has_dinner' => $validated['has_dinner'],
                'dinner_time' => $validated['dinner_time'] ?? null,
                'description' => $validated['description'] ?? null,
                'response_deadline_at' => $deadline,
                'notify_by_email' => $validated['notify_by_email'],
            ]);

            foreach ($removed as $guest) {
                $guest->delete();
            }

            $added = [];
            foreach ($players as $player) {
                if (! in_array($player->id, $existingIds, true)) {
                    $added[] = (int) $locked->invitations()->create([
                        'player_id' => $player->id,
                        'display_name' => $player->name,
                        'color' => $player->color,
                    ])->id;
                }
            }

            // Con la quedada ya abierta, los nuevos reciben la invitación
            // (al confirmarse la transacción); los demás no la repiten.
            rescue(fn () => app(MeetupGuestNotifier::class)->guestsAdded($locked, $added));

            // No se modifican las respuestas ni los enlaces
            // personales de los invitados que se conservan.
        }, 3);

        $next = route('meetups.show', $meetup);
        if ($request->query('volver') === 'asistencia') {
            return redirect()->to($next.'#asistencia')
                ->with('meetup_attendance_updated', $meetup->id);
        }

        return redirect()->to($next)->with('success', 'Quedada actualizada.');
    }
}
