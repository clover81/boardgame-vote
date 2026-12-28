<?php

namespace App\Http\Controllers;

use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Services\GroupPlayerStatisticsService;
use App\Services\GuestPushSender;
use App\Services\PlayerAccountLinkService;
use App\Support\PhoneNumber;
use App\Support\PlayerAlertsLink;
use App\Support\PlayerGameInterests;
use App\Support\PlayScores;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PlayerController extends Controller
{
    public function index(Request $request): Response
    {
        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->orderBy('name')
            ->get(['id', 'name', 'is_active', 'color']);

        return Inertia::render('players/index', [
            'players' => $players,
        ]);
    }

    public function show(
        Request $request,
        Player $player
    ): Response {
        $userId = $request->user()->id;

        abort_unless(
            $player->created_by === $userId,
            403
        );

        /*
        |--------------------------------------------------------------------------
        | Partidas del jugador registradas por el usuario actual
        |--------------------------------------------------------------------------
        */

        $plays = Play::query()
            ->where('plays.created_by', $userId)
            ->whereHas('players', fn ($query) => $query->where('players.id', $player->id));

        $gameDetails = fn ($query) => $query
            ->select(['id', 'name', 'image_url'])
            ->withExists(['collections as can_view' => fn ($collections) => $collections
                ->where('game_collections.created_by', $userId)]);

        $gamesPlayed = (clone $plays)
            ->select('game_id')
            ->selectRaw('COUNT(*) AS plays_count, MAX(played_at) AS last_played_at')
            ->groupBy('game_id')
            ->with(['game' => $gameDetails])
            ->withCasts(['last_played_at' => 'date'])
            ->get();

        $topGames = $gamesPlayed
            ->map(fn (Play $summary) => [
                'id' => $summary->game->id,
                'name' => $summary->game->name,
                'image_url' => $summary->game->image_url,
                'can_view' => (bool) $summary->game->getAttribute('can_view'),
                'plays_count' => (int) $summary->getAttribute('plays_count'),
                'last_played_at' => $summary->getAttribute('last_played_at')->format('Y-m-d'),
            ])
            ->sort(fn (array $a, array $b) => ($b['plays_count'] <=> $a['plays_count']) ?: strcmp($a['name'], $b['name']))
            ->take(5)
            ->values();

        $frequentPlayers = (clone $plays)
            ->join('play_player', 'play_player.play_id', '=', 'plays.id')
            ->join('players', 'players.id', '=', 'play_player.player_id')
            ->where('players.id', '<>', $player->id)
            ->select('players.id', 'players.name', 'players.created_by')
            ->selectRaw('COUNT(*) AS plays_together')
            ->groupBy('players.id', 'players.name', 'players.created_by')
            ->orderByDesc('plays_together')
            ->orderBy('players.name')
            ->orderBy('players.id')
            ->limit(5)
            ->toBase()
            ->get()
            ->map(fn ($companion) => [
                'id' => $companion->id,
                'name' => $companion->name,
                'can_view' => (int) $companion->created_by === (int) $userId,
                'plays_together' => (int) $companion->plays_together,
            ]);

        $recent = $plays
            ->with(['game' => $gameDetails, 'expansion:id,name', 'players:id,name'])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'game_id', 'expansion_id', 'played_at', 'notes', 'team_result', 'team_score']);

        $recentPlays = $recent
            ->map(function (Play $play) {
                return [
                    'id' => $play->id,
                    'played_at' => $play->played_at->format('Y-m-d'),
                    'notes' => $play->notes,
                    'team_result' => $play->team_result,
                    'team_score' => PlayScores::present($play->team_score),
                    'game' => [
                        'id' => $play->game->id,
                        'name' => $play->game->name,
                        'image_url' => $play->game->image_url,
                        'can_view' => (bool) $play->game->getAttribute('can_view'),
                    ],
                    'expansion' => $play->expansion
                        ? [
                            'id' => $play->expansion->id,
                            'name' => $play->expansion->name,
                        ]
                        : null,
                    'players' => $play->players
                        ->map(fn (Player $playPlayer) => [
                            'id' => $playPlayer->id,
                            'name' => $playPlayer->name,
                            // En las cooperativas cuenta el resultado del equipo.
                            'is_winner' => $play->team_result === null
                                && (bool) $playPlayer->getRelationValue('pivot')?->getAttribute('is_winner'),
                            'score' => PlayScores::participantScore($playPlayer),
                        ])
                        ->values(),
                ];
            })
            ->values();

        $linkedAccounts = User::query()
            ->where('profile_player_id', $player->id)
            ->orderBy('id')
            ->get([
                'id',
                'name',
                'email',
                'email_verified_at',
                'group_statistics_player_id',
                'share_wishlist',
            ]);

        $linkedAccount = $linkedAccounts->count() === 1
            ? $linkedAccounts->first()
            : null;

        $pendingInvitation = DB::table('player_account_invitations')
            ->where('player_id', $player->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first(['email', 'expires_at', 'token_hash', 'share_statistics']);

        $generated = $request->hasSession()
            ? $request->session()->get('player_account_invitation')
            : null;

        $generatedToken = is_array($generated)
            && (int) ($generated['player_id'] ?? 0) === $player->id
                ? ($generated['token'] ?? null)
                : null;

        $invitationUrl = is_string($generatedToken)
            && preg_match('/^[a-f0-9]{64}$/D', $generatedToken)
            && $player->is_active
            && $linkedAccounts->isEmpty()
            && $pendingInvitation !== null
            && hash_equals(
                $pendingInvitation->token_hash,
                hash('sha256', $generatedToken)
            )
                ? url('/join/'.$generatedToken)
                : null;

        $generatedAlerts = $request->hasSession()
            ? $request->session()->get('player_alerts_link')
            : null;
        $alertsToken = is_array($generatedAlerts)
            && (int) ($generatedAlerts['player_id'] ?? 0) === $player->id
                ? ($generatedAlerts['token'] ?? null)
                : null;

        $record = collect(app(GroupPlayerStatisticsService::class)->summarizeForGroup((int) $userId)['ranking'])
            ->firstWhere('id', $player->id);

        return Inertia::render('players/show', [
            // Lo que ha propuesto y, si la comparte, su lista «Me apetece».
            'interests' => PlayerGameInterests::for(
                $player,
                (int) $userId,
                $linkedAccount !== null && $linkedAccount->hasVerifiedEmail() ? $linkedAccount : null,
            ),
            'alerts' => [
                'enabled' => GuestPushSender::enabled(),
                // Todos los móviles a los que le llega, también los de su cuenta.
                'devices' => GuestPushSender::forPlayer($player->id)->count(),
                // Los que activó con un enlace de invitado (los que se pueden quitar desde aquí).
                'guest_devices' => $player->pushSubscriptions()->count(),
                // Con cuenta, los avisos los gestiona él desde Inicio o Ajustes.
                'account' => $linkedAccount !== null && $linkedAccount->hasVerifiedEmail(),
                'pending' => $player->alerts_token_hash !== null,
                // Cómo le llegan hoy los avisos por correo, para el resumen.
                'email' => match (true) {
                    $player->contact_email === null => 'none',
                    $player->email_unsubscribed_at !== null => 'unsubscribed',
                    ! MeetupPhaseChanged::enabled() => 'disabled',
                    default => 'active',
                },
                // Solo justo después de generarlo: luego solo queda la huella.
                'url' => $player->is_active && PlayerAlertsLink::matches($player, $alertsToken)
                    ? PlayerAlertsLink::url($player, (string) $alertsToken)
                    : null,
            ],
            // ¿Este jugador es el propio organizador?
            'selfPlayer' => [
                'is_self' => (int) $request->user()->self_player_id === $player->id,
                // Solo se ofrece mientras no haya marcado ninguno.
                'can_mark' => $player->is_active && $linkedAccounts->isEmpty() && $request->user()->self_player_id === null,
            ],
            'accountLink' => [
                'version' => PlayerAccountLinkService::panelVersion($player, $linkedAccounts, $pendingInvitation?->token_hash),
                'conflict' => $linkedAccounts->count() > 1,
                'account' => $linkedAccount ? [
                    'name' => $linkedAccount->name,
                    'verified' => $linkedAccount->hasVerifiedEmail(),
                    // Pista del correo al que debe llegarle la confirmación.
                    'email_hint' => $linkedAccount->hasVerifiedEmail() ? null : self::maskEmail((string) $linkedAccount->email),
                    'share_statistics' => (int) $linkedAccount->group_statistics_player_id
                            === $player->id,
                ] : null,
                'pending' => $pendingInvitation ? [
                    'email' => $pendingInvitation->email,
                    'share_statistics' => (bool) $pendingInvitation->share_statistics,
                    'expires_at' => $pendingInvitation->expires_at,
                ] : null,
                'invitation_url' => $invitationUrl,
            ],
            'player' => [
                'id' => $player->id,
                'name' => $player->name,
                'is_active' => $player->is_active,
                'color' => $player->color,
            ],
            'stats' => [
                // Victorias con el mismo criterio que las estadísticas del grupo.
                'wins' => (int) ($record['wins'] ?? 0),
                'known_results' => (int) ($record['known_results'] ?? 0),
                'win_rate' => $record['win_rate'] ?? null,
                'team_wins' => (int) ($record['team_wins'] ?? 0),
                'known_team_results' => (int) ($record['known_team_results'] ?? 0),
                'total_plays' => (int) $gamesPlayed->sum('plays_count'),
                'unique_games' => $gamesPlayed->count(),
                'last_played_at' => $recent->first()?->played_at?->format('Y-m-d'),
            ],
            'top_games' => $topGames,
            'frequent_players' => $frequentPlayers,
            'recent_plays' => $recentPlays,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('players/create');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', Rule::in(Player::COLORS)],
            'submission_key' => ['nullable', 'uuid'],
            ...$this->contactRules(),
        ]);
        $userId = (int) $request->user()->id;
        $key = $validated['submission_key'] ?? null;

        // Un reenvío del mismo formulario (doble toque, reintento sin
        // conexión) responde como el primero, sin crear otro jugador. Dos
        // formularios distintos sí crean dos jugadores aunque se llamen igual.
        $alreadyCreated = fn (): ?int => $key === null ? null : Player::query()
            ->where('created_by', $userId)->where('submission_key', $key)->value('id');

        $playerId = $alreadyCreated();

        if ($playerId === null) {
            try {
                $playerId = Player::create([
                    'created_by' => $userId,
                    'name' => $validated['name'],
                    'color' => $validated['color'] ?? 'violet',
                    ...$this->contactAttributes($validated),
                    'is_active' => true,
                    'submission_key' => $key,
                ])->id;
            } catch (UniqueConstraintViolationException $exception) {
                // Dos envíos a la vez: el índice único deja pasar uno.
                $playerId = $alreadyCreated() ?? throw $exception;
            }
        }

        // Desde el formulario de una sesión (fetch, sin salir de él): el
        // jugador exacto de este envío, también si es un reintento. La
        // respuesta pertenece a esta petición, no a la sesión que comparten
        // las pestañas, así que dos formularios a la vez no se mezclan.
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            // Los datos guardados de verdad (en un reintento, los del primer
            // envío): el formulario lo añade a su lista sin otra petición.
            $player = Player::query()->whereKey($playerId)->firstOrFail(['id', 'name', 'color']);

            return response()->json(['player' => [
                'id' => (int) $player->id,
                'name' => $player->name,
                'color' => $player->color,
            ]]);
        }

        return redirect()->route('players.index')
            ->with('success', 'Jugador añadido correctamente.');
    }

    public function edit(Request $request, Player $player): Response
    {
        abort_unless($player->created_by === $request->user()->id, 403);

        return Inertia::render('players/edit', [
            'player' => [
                ...$player->only(['id', 'name', 'color', 'contact_email', 'contact_phone']),
                'email_unsubscribed' => $player->email_unsubscribed_at !== null,
                'account_email' => $this->knownAccountEmail($player),
            ],
        ]);
    }

    /**
     * Correo conocido de su cuenta en Clover: el de la cuenta vinculada o, si
     * aún no ha aceptado, el de la invitación. Ambos los escribió el propio
     * organizador al invitarle, así que no revela nada nuevo.
     *
     * @return array{email: string, source: 'account'|'invitation'}|null
     */
    private function knownAccountEmail(Player $player): ?array
    {
        $account = User::query()
            ->where('profile_player_id', $player->id)
            ->whereNotNull('email_verified_at')
            ->value('email');

        if (is_string($account) && $account !== '') {
            return ['email' => Str::lower($account), 'source' => 'account'];
        }

        $invited = DB::table('player_account_invitations')
            ->where('player_id', $player->id)
            ->value('email');

        return is_string($invited) && $invited !== ''
            ? ['email' => Str::lower($invited), 'source' => 'invitation']
            : null;
    }

    public function update(Request $request, Player $player): RedirectResponse
    {
        abort_unless($player->created_by === $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['sometimes', 'nullable', Rule::in(Player::COLORS)],
            ...$this->contactRules(),
        ]);

        $contact = $this->contactAttributes($validated);

        // Un correo nuevo vuelve a recibir avisos; el mismo correo respeta
        // la baja que pidió su dueño.
        if (array_key_exists('contact_email', $contact)
            && $contact['contact_email'] !== $player->contact_email) {
            $contact['email_unsubscribed_at'] = null;
        }

        $player->update([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? $player->color,
            ...$contact,
        ]);

        // Editado desde su ficha: se vuelve a ella, con el origen que tenía
        // (hasta dos fichas de jugador anteriores); si no, al listado.
        $back = $request->query('back');
        $ownPage = route('players.show', $player, false);
        $returnsToPage = is_string($back) && preg_match(
            '~^'.preg_quote($ownPage, '~')
                .'(?:\?back=%2Fplayers%2F[1-9][0-9]*(?:%3Fback%3D%252Fplayers%252F[1-9][0-9]*)?)?$~D',
            $back,
        ) === 1;

        return ($returnsToPage ? redirect()->to($back) : redirect()->route('players.index'))
            ->with('success', 'Jugador actualizado correctamente.');
    }

    /** @return array<string, list<mixed>> */
    private function contactRules(): array
    {
        return [
            'contact_email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && PhoneNumber::normalize($value) === null) {
                    $fail('Escribe un teléfono válido, con prefijo si no es español (por ejemplo, +34 600 111 222).');
                }
            }],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string|null>
     */
    private function contactAttributes(array $validated): array
    {
        $contact = [];

        if (array_key_exists('contact_email', $validated)) {
            $email = trim((string) $validated['contact_email']);
            $contact['contact_email'] = $email === '' ? null : mb_strtolower($email);
        }

        if (array_key_exists('contact_phone', $validated)) {
            $contact['contact_phone'] = PhoneNumber::normalize($validated['contact_phone']);
        }

        return $contact;
    }

    public function toggle(Request $request, Player $player): RedirectResponse
    {
        // Comprobar que el jugador pertenece
        // al usuario autenticado.
        abort_unless(
            $player->created_by === $request->user()->id,
            403
        );

        $player->update([
            'is_active' => ! $player->is_active,
        ]);

        return redirect()
            ->route('players.index');
    }

    /** «m•••@example.com»: pista del correo sin mostrarlo entero. */
    private static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
