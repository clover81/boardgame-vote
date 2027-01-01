<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Services\GroupCatalogLinks;
use App\Services\GroupStatisticsService;
use App\Support\Availability\AvailabilityPollList;
use App\Support\FriendInvitations;
use App\Support\MeetupJourney;
use App\Support\MeetupPollSlots;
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
        // La ruta reutiliza la instancia del controlador: nada de una
        // petición anterior.
        $this->journeys = [];

        $userId = $request->user()->id;

        $openPollsQuery = Poll::query()
            ->where('created_by', $userId)
            ->where('status', 'open');

        $openPollsCount = (clone $openPollsQuery)->count();

        $openPolls = $openPollsQuery
            ->with('meetup:id,has_second_game')
            ->withCount(['participants', 'candidates'])
            ->latest()
            ->orderByDesc('id')
            ->take(5)
            ->get();

        // Las de una misma sesión juntas y en orden: juego 1 antes que juego 2.
        $groupOrder = $openPolls->map(fn (Poll $poll) => $poll->meetup_id ?? 'poll-'.$poll->id)->unique()->values()->flip();
        $openPolls = $openPolls
            ->sortBy([
                fn (Poll $a, Poll $b) => $groupOrder[$a->meetup_id ?? 'poll-'.$a->id] <=> $groupOrder[$b->meetup_id ?? 'poll-'.$b->id],
                fn (Poll $a, Poll $b) => ($a->meetup_slot ?? 0) <=> ($b->meetup_slot ?? 0),
            ])
            ->values()
            ->map(fn (Poll $poll) => [
                'id' => $poll->id,
                'name' => self::pollName($poll),
                'slot_label' => self::slotLabel($poll),
                'participants_count' => $poll->participants_count,
                'candidates_count' => $poll->candidates_count,
            ]);

        // Comprobar la existencia sin cargar en PHP todos los IDs del historial.
        $ownPlays = fn ($plays) => $plays->where('plays.created_by', $userId);

        // Solo votaciones originales: la partida de un desempate se registra
        // en la original, así que la ronda nunca queda «pendiente». Tampoco
        // la original mientras su desempate está abierto: ya sale en marcha.
        $pendingPlaysQuery = Poll::query()
            ->where('created_by', $userId)
            ->where('status', 'closed')
            ->whereNull('tie_break_for_poll_id')
            ->whereDoesntHave('plays', $ownPlays)
            ->whereDoesntHave('tieBreakPoll', fn ($query) => $query->where(fn ($round) => $round
                ->where('status', 'open')
                ->orWhereHas('plays', $ownPlays)));

        $pendingPlaysCount = (clone $pendingPlaysQuery)->count();

        $pendingPlays = $pendingPlaysQuery
            ->with(['meetup:id,has_second_game', 'candidates', 'tieBreakPoll.candidates'])
            ->latest()
            ->orderByDesc('id')
            ->take(5)
            ->get();
        $ties = PollDecision::unresolvedTies($pendingPlays);
        $pendingPlays = $pendingPlays->map(fn (Poll $poll) => [
            'id' => $poll->id,
            'name' => self::pollName($poll),
            'slot_label' => self::slotLabel($poll),
            // Con empate no toca registrar la partida, sino resolverlo.
            'is_tied' => $ties[$poll->id],
        ]);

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
            // Consultas de «Buscar fecha entre todos» pendientes.
            'availability' => AvailabilityPollList::forUser($request->user()),
            // También el organizador puede guardar lo que le apetece jugar.
            // Solo se enlaza su catálogo si ya lo tiene compartido.
            'ownCatalog' => app(GroupCatalogLinks::class)->forCatalog($userId),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function recentPlays(int $ownerId, bool $shared = false): array
    {
        return array_values(Play::query()
            ->where('created_by', $ownerId)
            ->with([
                'game',
                'expansion',
                'players' => fn ($query) => $query->when($shared, fn ($players) => $players
                    ->where('players.created_by', $ownerId)),
            ])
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
                        'is_winner' => $play->isIndividualWinner($player),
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

        $meetups = FriendInvitations::forUser($user);

        $groupAccess = $statistics->authorizedPlayer($user) !== null;

        return [
            'meetups' => $meetups,
            'group_access' => $groupAccess,
            'catalog' => app(GroupCatalogLinks::class)->forCatalog((int) $player->created_by),
            // ¿Ve el organizador su lista «Me apetece jugar»? Lo decide él.
            'wishlist_sharing' => [
                'shared' => (bool) $user->share_wishlist,
                'organizer' => (string) $player->creator?->name,
            ],
            // Solo si no tiene partidas propias que enseñar.
            'group_plays' => $groupAccess && $withoutOwnPlays ? $this->recentPlays((int) $player->created_by, shared: true) : [],
            // ¿Organiza también él? Si no, sus atajos son los del grupo.
            'organizes' => Player::query()->where('created_by', $user->id)->exists(),
            // Sin nada a la vista, su Inicio no queda vacío: cómo acabó la
            // última sesión a la que fue invitado (es su propia invitación).
            'last_meetup' => $meetups === [] ? $this->lastFriendMeetup($player) : null,
        ];
    }

    /**
     * Última sesión pasada a la que invitaron al jugador, con lo que se
     * jugó (o el juego elegido, si aún no se ha registrado la partida).
     *
     * @return array{id: int, name: string, starts_on: string, url: string, games: list<array{game: string, winners: list<string>, team_result: 'won'|'lost'|null}>}|null
     */
    private function lastFriendMeetup(Player $player): ?array
    {
        $meetup = Meetup::query()
            ->where('created_by', $player->created_by)
            ->whereIn('status', ['open', 'closed'])
            ->where('starts_on', '<', now(self::TIMEZONE)->toDateString())
            ->whereHas('invitations', fn (Builder $query) => $query->where('player_id', $player->id))
            ->chronological(latestFirst: true)
            ->first();

        if ($meetup === null) {
            return null;
        }

        $games = $meetup->skip_voting ? PollDecision::manualPlaySummaries($meetup) : [];

        if (! $meetup->skip_voting) {
            $polls = Poll::query()
                ->where('meetup_id', $meetup->id)
                ->where('created_by', $player->created_by)
                ->whereNull('tie_break_for_poll_id')
                ->orderBy('meetup_slot')
                ->get();

            foreach ($polls as $poll) {
                $plays = PollDecision::playSummaries($poll);
                $winner = PollDecision::outcome($poll)['winner'];

                if ($plays === [] && $winner !== null) {
                    $plays = [['game' => $winner, 'winners' => [], 'team_result' => null]];
                }

                $games = [...$games, ...$plays];
            }
        }

        return [
            'id' => $meetup->id,
            'name' => $meetup->name,
            'starts_on' => $meetup->starts_on->format('Y-m-d'),
            'url' => '/group/activity/'.$meetup->id.'/invitation',
            'games' => $games,
        ];
    }

    /**
     * Próxima sesión con todo lo necesario para mostrar su fase y el
     * siguiente paso del organizador, y las siguientes en una lista corta.
     *
     * @return array{0: array<string, mixed>|null, 1: list<array<string, mixed>>}
     */
    private function upcomingMeetups(int $userId): array
    {
        $today = now(self::TIMEZONE)->toDateString();
        $query = fn () => Meetup::query()
            ->where('created_by', $userId)
            ->withCount([
                'invitations',
                'invitations as responded_count' => fn (Builder $query) => $query->whereNotNull('responded_at'),
                'invitations as attending_count' => fn (Builder $query) => $query
                    ->whereNotNull('responded_at')
                    ->where('first_game', 'yes'),
            ]);

        $meetups = $query()
            ->whereIn('status', ['draft', 'open', 'closed'])
            ->whereDate('starts_on', '>=', $today)
            ->chronological()
            ->take(4)
            ->get();

        // El día después toca registrar la partida: una sesión de la última
        // semana con partida pendiente va delante de la próxima.
        $recent = $query()
            ->whereIn('status', ['open', 'closed'])
            ->whereDate('starts_on', '<', $today)
            ->whereDate('starts_on', '>=', now(self::TIMEZONE)->subDays(7)->toDateString())
            ->chronological(latestFirst: true)
            ->get()
            ->first(fn (Meetup $meetup) => $this->journey($meetup)->playPending());

        if ($recent !== null) {
            $meetups = $meetups->take(3)->prepend($recent);
        }

        $summary = fn (Meetup $meetup) => [
            'id' => $meetup->id,
            'name' => $meetup->name,
            'starts_on' => $meetup->starts_on->toDateString(),
            'first_game_time' => $meetup->first_game_time,
            'status' => $meetup->status,
            'invitations_count' => (int) $meetup->getAttribute('invitations_count'),
            'responded_count' => (int) $meetup->getAttribute('responded_count'),
            'attending_count' => (int) $meetup->getAttribute('attending_count'),
            'phase_label' => in_array($meetup->status, ['open', 'closed'], true)
                ? $this->journey($meetup)->phaseLabel()
                : null,
            'has_second_game' => $meetup->has_second_game,
            // Qué progreso mostrar según la fase, y los votos de cada partida.
            'progress_phase' => in_array($meetup->status, ['open', 'closed'], true)
                ? $this->journey($meetup)->progressPhase()
                : null,
            'vote_progress' => in_array($meetup->status, ['open', 'closed'], true)
                ? $this->journey($meetup)->voteProgress()
                : [],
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
            ->with(['candidates.game', 'tieBreakPoll.candidates'])
            ->get(['id', 'created_by', 'status', 'meetup_slot', 'tie_break_for_poll_id', 'tie_break_draw_winner_game_id', 'single_choice', 'ranking_slots', 'scoring_version'])
            ->map(function (Poll $poll) {
                // Los votos se cuentan una vez: el empate sale del resultado.
                $outcome = PollDecision::outcome($poll);
                $plays = PollDecision::playSummaries($poll);

                return [
                    'id' => $poll->id,
                    'status' => $poll->status,
                    'meetup_slot' => $poll->meetup_slot,
                    'has_registered_play' => $plays !== [],
                    'is_tied' => $outcome['tied_games'] !== [],
                    ...$outcome,
                    'plays' => $plays,
                ];
            })
            ->values()
            ->all();

        $journey = in_array($next->status, ['open', 'closed'], true)
            ? $this->journey($next)
            : null;

        return [
            [
                ...$summary($next),
                'skip_voting' => $next->skip_voting,
                // Puede ser la sesión de ayer con la partida pendiente.
                'has_passed' => $next->hasPassed(),
                'can_edit' => true,
                'can_change_voting_mode' => true,
                'polls' => $polls,
                'journey' => $journey?->toArray(),
            ],
            array_values($meetups->slice(1)->map($summary)->all()),
        ];
    }

    /** @var array<int, MeetupJourney> */
    private array $journeys = [];

    /** El recorrido de cada sesión se monta una sola vez por petición. */
    private function journey(Meetup $meetup): MeetupJourney
    {
        return $this->journeys[$meetup->id] ??= MeetupJourney::forOrganizer($meetup);
    }

    /** "Segunda partida" cuando la sesión tiene dos: el nombre largo se corta en el móvil. */
    private static function slotLabel(Poll $poll): ?string
    {
        if (! $poll->meetup?->has_second_game || $poll->meetup_slot === null) {
            return null;
        }

        return MeetupPollSlots::name((int) $poll->meetup_slot);
    }

    /**
     * "Sábado · Primera partida" → "Sábado": el turno ya va en la línea
     * de debajo, y así no se pierde al cortarse un nombre largo.
     */
    private static function pollName(Poll $poll): string
    {
        return self::slotLabel($poll) === null
            ? $poll->name
            : MeetupPollSlots::withoutSuffix($poll->name);
    }
}
