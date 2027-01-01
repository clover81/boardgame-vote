<?php

namespace App\Support;

use App\Models\AvailabilityPoll;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Notifications\MeetupResponseReceived;
use App\Services\GuestPushSender;
use App\Services\MeetupResponseService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel del organizador de una sesión: datos, invitados con su respuesta,
 * contacto y enlaces, votaciones de la sesión y fases que ven los
 * invitados.
 */
final class MeetupShowPage
{
    public static function render(Request $request, Meetup $meetup): Response
    {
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

        $canEdit = MeetupForm::canEdit($meetup);

        return Inertia::render('meetups/show', [
            'fromAvailability' => AvailabilityPoll::query()->where('meetup_id', $meetup->id)->value('id'),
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
                        ...Arr::except(MeetupPollAttendance::differences($poll, $availableInvitations), ['missing_invitations', 'unconfirmed_participants']),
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
}
