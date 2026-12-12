<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Services\GroupStatisticsService;
use App\Support\MeetupJourney;
use App\Support\PollDecision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const TIMEZONE = 'Europe/Madrid';

    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $openPollsQuery = Poll::query()
            ->where('created_by', $userId)
            ->where('status', 'open');

        $openPollsCount = (clone $openPollsQuery)->count();

        $openPolls = $openPollsQuery
            ->withCount(['participants', 'candidates'])
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Poll $poll) => [
                'id' => $poll->id,
                'name' => $poll->name,
                'participants_count' => $poll->participants_count,
                'candidates_count' => $poll->candidates_count,
            ]);

        $registeredPollIds = Play::query()
            ->where('created_by', $userId)
            ->whereNotNull('poll_id')
            ->pluck('poll_id');

        $pendingPlaysQuery = Poll::query()
            ->where('created_by', $userId)
            ->where('status', 'closed')
            ->whereNotIn('id', $registeredPollIds);

        $pendingPlaysCount = (clone $pendingPlaysQuery)->count();

        $pendingPlays = $pendingPlaysQuery
            ->latest()
            ->take(5)
            ->get(['id', 'name']);

        $recentPlays = $this->recentPlays($userId);

        [$nextMeetup, $upcomingMeetups] = $this->upcomingMeetups($userId);

        return Inertia::render('Dashboard', [
            'today' => now(self::TIMEZONE)->toDateString(),
            'nextMeetup' => $nextMeetup,
            'upcomingMeetups' => $upcomingMeetups,
            'summary' => [
                'open_polls_count' => $openPollsCount,
                'pending_plays_count' => $pendingPlaysCount,
            ],
            'openPolls' => $openPolls,
            'pendingPlays' => $pendingPlays,
            'recentPlays' => $recentPlays,
            // Un amigo con cuenta ligada a su jugador no ve las estadísticas
            // del grupo hasta confirmar su correo: se le avisa y puede reenviarlo.
            'emailVerification' => $request->user()->profile_player_id !== null
                && ! $request->user()->hasVerifiedEmail()
                    ? ['email' => $request->user()->email]
                    : null,
            'friend' => $this->friendHome($request->user(), $recentPlays === []),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function recentPlays(int $ownerId): array
    {
        return array_values(Play::query()
            ->where('created_by', $ownerId)
            ->with(['game', 'expansion', 'players'])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->take(5)
            ->get()
            ->map(fn (Play $play) => [
                'id' => $play->id,
                'played_at' => $play->played_at->format('Y-m-d'),
                'team_result' => $play->team_result,
                'game' => [
                    'id' => $play->game->id,
                    'name' => $play->game->name,
                    'image_url' => $play->game->image_url,
                ],
                'expansion' => $play->expansion
                    ? [
                        'id' => $play->expansion->id,
                        'name' => $play->expansion->name,
                    ]
                    : null,
                'players' => $play->players
                    ->map(fn ($player) => [
                        'id' => $player->id,
                        'name' => $player->name,
                        'color' => $player->color,
                        'is_winner' => (bool) data_get($player, 'pivot.is_winner'),
                    ])
                    ->values(),
            ])
            ->all());
    }

    /**
     * Inicio de un amigo con cuenta ligada a su jugador: sus próximas
     * invitaciones (solo las suyas) y, si el organizador comparte las
     * estadísticas, las últimas partidas del grupo.
     *
     * @return array<string, mixed>|null
     */
    private function friendHome(User $user, bool $withoutOwnPlays): ?array
    {
        $statistics = app(GroupStatisticsService::class);
        $player = $statistics->linkedPlayer($user);

        if ($player === null) {
            return null;
        }

        $meetups = Meetup::query()
            ->where('created_by', $player->created_by)
            ->whereIn('status', ['open', 'closed'])
            ->where('starts_on', '>=', now(self::TIMEZONE)->toDateString())
            ->whereHas('invitations', fn (Builder $query) => $query->where('player_id', $player->id))
            ->with(['invitations' => fn ($query) => $query->where('player_id', $player->id)])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->take(5)
            ->get()
            ->map(function (Meetup $meetup) {
                /** @var MeetupInvitation $guest */
                $guest = $meetup->invitations->first();
                $view = MeetupJourney::forGuest($meetup, $guest)->view();

                [$phase, $action] = match ($view) {
                    'attendance' => $meetup->acceptsResponses()
                        ? ['Confirmación abierta', $guest->hasResponded() ? 'Modificar asistencia' : 'Confirmar asistencia']
                        : ['Asistencia cerrada', 'Ver invitación'],
                    'poll' => ['Votación abierta', 'Votar'],
                    'results' => ['Juego elegido', 'Ver resultado'],
                    'play' => ['Partida', 'Ver partida'],
                    default => ['En preparación', 'Ver invitación'],
                };

                return [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->format('Y-m-d'),
                    'phase' => $phase,
                    'action' => $action,
                    'url' => '/group/activity/'.$meetup->id.'/invitation',
                ];
            })
            ->values()
            ->all();

        $groupAccess = $statistics->authorizedPlayer($user) !== null;

        return [
            'meetups' => $meetups,
            'group_access' => $groupAccess,
            // Solo si no tiene partidas propias que enseñar.
            'group_plays' => $groupAccess && $withoutOwnPlays ? $this->recentPlays((int) $player->created_by) : [],
            // ¿Organiza también él? Si no, sus atajos son los del grupo.
            'organizes' => Player::query()->where('created_by', $user->id)->exists(),
        ];
    }

    /**
     * Próxima quedada con todo lo necesario para mostrar su fase y el
     * siguiente paso del organizador, y las siguientes en una lista corta.
     *
     * @return array{0: array<string, mixed>|null, 1: list<array<string, mixed>>}
     */
    private function upcomingMeetups(int $userId): array
    {
        $meetups = Meetup::query()
            ->where('created_by', $userId)
            ->whereIn('status', ['draft', 'open', 'closed'])
            ->whereDate('starts_on', '>=', now(self::TIMEZONE)->toDateString())
            ->withCount([
                'invitations',
                'invitations as responded_count' => fn (Builder $query) => $query->whereNotNull('responded_at'),
                'invitations as attending_count' => fn (Builder $query) => $query
                    ->whereNotNull('responded_at')
                    ->where('first_game', 'yes'),
            ])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->take(4)
            ->get();

        $summary = fn (Meetup $meetup) => [
            'id' => $meetup->id,
            'name' => $meetup->name,
            'starts_on' => $meetup->starts_on->toDateString(),
            'first_game_time' => $meetup->first_game_time,
            'status' => $meetup->status,
            'invitations_count' => (int) $meetup->getAttribute('invitations_count'),
            'responded_count' => (int) $meetup->getAttribute('responded_count'),
            'attending_count' => (int) $meetup->getAttribute('attending_count'),
        ];

        $next = $meetups->first();

        if (! $next) {
            return [null, []];
        }

        $polls = Poll::query()
            ->where('created_by', $userId)
            ->where('meetup_id', $next->id)
            ->whereNull('tie_break_for_poll_id')
            ->orderBy('meetup_slot')
            ->withExists('plays as has_registered_play')
            ->get(['id', 'status', 'meetup_slot', 'tie_break_for_poll_id'])
            ->map(fn (Poll $poll) => [
                'id' => $poll->id,
                'status' => $poll->status,
                'meetup_slot' => $poll->meetup_slot,
                'has_registered_play' => (bool) $poll->getAttribute('has_registered_play'),
                'is_tied' => PollDecision::hasUnresolvedTie($poll),
            ])
            ->values()
            ->all();

        return [
            [
                ...$summary($next),
                'has_second_game' => $next->has_second_game,
                'skip_voting' => $next->skip_voting,
                'can_edit' => true,
                'polls' => $polls,
                'journey' => in_array($next->status, ['open', 'closed'], true)
                    ? MeetupJourney::forOrganizer($next)->toArray()
                    : null,
            ],
            array_values($meetups->slice(1)->map($summary)->all()),
        ];
    }
}
