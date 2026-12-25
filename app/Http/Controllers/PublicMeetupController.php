<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Poll;
use App\Services\MeetupResponseService;
use App\Services\PublicPollVote;
use App\Support\GameWishlist;
use App\Support\MeetupCalendar;
use App\Support\MeetupGameSuggestions;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
use App\Support\MeetupPollAttendance;
use App\Support\MeetupPollSlots;
use App\Support\PublicCatalogCards;
use App\Support\PublicPollPage;
use App\Support\RemovedInvitationPage;
use App\Support\UiPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PublicMeetupController extends Controller
{
    private function findMeetup(string $token): Meetup
    {
        $meetup = Meetup::query()->where('public_token', $token)
            ->where('status', '!=', 'draft')->firstOrFail();
        UiPalette::useOwnerPalette($meetup->created_by);

        return $meetup;
    }

    // The old common link never discloses a guest list or accepts answers.
    public function show(string $token): Response
    {
        $this->findMeetup($token);

        return Inertia::render('meetups/access', [
            'recoverUrl' => route('meetups.public.recover', $token),
        ]);
    }

    public function respond(): never
    {
        abort(403, 'Utiliza tu enlace personal.');
    }

    public function redirectGuest(int $invitation, string $code): SymfonyResponse
    {
        if (RemovedInvitationPage::applies($invitation)) {
            return RemovedInvitationPage::render();
        }

        [$meetup, $guest] = MeetupPersonalLink::findByShortCode($invitation, $code);

        return redirect()->to(MeetupPersonalLink::url($meetup, $guest));
    }

    public function showForGuest(Request $request, string $token, int $invitation, string $credential): Response|SymfonyResponse
    {
        if (RemovedInvitationPage::applies($invitation)) {
            return RemovedInvitationPage::render(Meetup::query()
                ->where('public_token', $token)
                ->where('status', '!=', 'draft')
                ->with('creator:id,name')
                ->first());
        }

        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        UiPalette::useOwnerPalette($meetup->created_by);
        $params = ['token' => $token, 'invitation' => $invitation, 'credential' => $credential];
        $eligibleSlots = MeetupGameSuggestions::eligibleSlots($meetup, $guest);

        // Un único enlace para toda la sesión: la fase visible depende de lo
        // que el organizador haya desbloqueado (o de la fase que se consulte).
        $journey = MeetupJourney::forGuest($meetup, $guest, $request->query('fase'), $request->query('juego'));
        $view = $journey->view();
        $slot = $journey->selectedSlot();

        if ($view === 'poll' && $slot['poll'] !== null && $slot['participant'] !== null) {
            return PublicPollPage::forParticipant($slot['poll'], $slot['participant'])->with([
                'journey' => $journey->toArray(),
                'voteUrl' => route('meetups.public.guest.vote', [...$params, 'poll' => $slot['poll']->id], false),
            ]);
        }

        if ($view === 'results' && $slot['original'] !== null) {
            return PublicPollPage::sharedResults($slot['original'])->with([
                'journey' => $journey->toArray(),
            ]);
        }

        $plays = $view === 'play' ? $journey->playsForSelectedSlot() : [];

        return Inertia::render('meetups/public', [
            'journey' => $journey->toArray(),
            'journeyView' => [
                'mode' => $view,
                'slot' => $journey->slot,
                'waiting' => $view === 'waiting' ? $this->waitingReason($journey) : null,
                'plays' => $plays,
            ],
            // «¿Ya lo jugasteis?»: los juegos que este invitado ha jugado en la
            // sesión, para ofrecerle quitarlos de su «Me apetece jugar».
            'playedWishlist' => $this->playedWishlist($request, $plays, $params),
            'meetup' => [
                'name' => $meetup->name,
                'starts_on' => $meetup->starts_on->toDateString(),
                'first_game_time' => $meetup->first_game_time,
                'has_second_game' => $meetup->has_second_game,
                'second_game_time' => $meetup->second_game_time,
                'has_dinner' => $meetup->has_dinner,
                'dinner_time' => $meetup->dinner_time,
                'description' => $meetup->description,
                'status' => $meetup->status,
                'accepting_responses' => $meetup->acceptsResponses(),
                'response_deadline' => $meetup->response_deadline_at
                    ?->setTimezone($meetup->timezone)->format('d/m/Y H:i'),
            ],
            'responseVersion' => MeetupResponseService::responseVersion($meetup, $guest),
            'ownResponse' => $guest->only([
                'id', 'display_name', 'color', 'first_game', 'second_game', 'dinner', 'comment',
            ]),
            'hasResponded' => $guest->hasResponded(),
            'attendanceProgress' => fn () => $guest->hasResponded() && $meetup->status !== 'cancelled'
                ? $this->attendanceProgress($meetup) : null,
            'suggestionSlots' => function () use ($meetup, $guest, $eligibleSlots, $params) {
                if ($eligibleSlots === []) {
                    return [];
                }

                $openSlots = MeetupGameSuggestions::openSlots($meetup, $eligibleSlots);
                $saved = $guest->suggestedGames()
                    ->whereIn('games.id', MeetupGameSuggestions::games($meetup)->select('games.id'))
                    ->orderBy('games.id')
                    ->get(['games.id'])->groupBy('pivot.meetup_slot');

                // Quien va a las dos partidas propone una sola vez: la misma lista vale
                // para ambas. Solo mientras las dos admiten propuestas.
                if (MeetupGameSuggestions::proposesForBoth($eligibleSlots, $openSlots)) {
                    return [[
                        'slot' => MeetupGameSuggestions::BOTH,
                        'game_ids' => $saved->flatten()->pluck('id')->unique()->sort()->values()->all(),
                        'proposals' => (object) MeetupGameSuggestions::proposalCounts($meetup, MeetupGameSuggestions::BOTH),
                        'save_url' => route('meetups.public.guest.suggestions', [...$params, 'slot' => MeetupGameSuggestions::BOTH]),
                    ]];
                }

                return array_map(fn (int $slot) => [
                    'slot' => $slot,
                    'game_ids' => $saved->get($slot, collect())->pluck('id')->all(),
                    // Solo números: los nombres de quien propone son del organizador.
                    'proposals' => (object) MeetupGameSuggestions::proposalCounts($meetup, $slot),
                    'save_url' => in_array($slot, $openSlots, true)
                        ? route('meetups.public.guest.suggestions', [...$params, 'slot' => $slot]) : null,
                ], $eligibleSlots);
            },
            'suggestionGames' => Inertia::optional(fn () => $eligibleSlots === [] ? [] : PublicCatalogCards::from(
                MeetupGameSuggestions::games($meetup),
                (int) $meetup->created_by,
            )->map(fn (array $game) => [
                ...$game,
                'detail_url' => route('meetups.public.guest.suggestion-game', [...$params, 'game' => $game['id']], false),
            ])),
            // Se pide junto con el catálogo de propuestas; la cuenta sale de la sesión.
            'suggestionWishlist' => Inertia::optional(fn () => GameWishlist::props(
                $request->user(),
                route('meetups.public.guest.wishlist.import', $params, false),
                $eligibleSlots === [] ? [] : MeetupGameSuggestions::games($meetup),
            )),
            'responseUrl' => route('meetups.public.guest.respond', $params),
            'calendarUrl' => $meetup->status !== 'cancelled'
                ? route('meetups.public.guest.calendar', $params) : null,
            'googleCalendarUrl' => $meetup->status !== 'cancelled'
                ? MeetupCalendar::googleUrl($meetup) : null,
            'personalLink' => MeetupPersonalLink::url($meetup, $guest),
        ]);
    }

    public function journeyStatus(string $token, int $invitation, string $credential): JsonResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        $journey = MeetupJourney::forGuest($meetup, $guest);

        return response()->json([
            'signature' => $journey->signature(),
            'current' => $journey->current,
        ])->header('Cache-Control', 'no-store');
    }

    public function vote(
        Request $request,
        string $token,
        int $invitation,
        string $credential,
        int $poll,
        PublicPollVote $votes
    ): RedirectResponse {
        return DB::transaction(function () use ($request, $token, $invitation, $credential, $poll, $votes): RedirectResponse {
            // Validar el enlace dentro de la transacción, antes de bloquear la
            // votación, para coordinar el voto con la cancelación y las bajas.
            [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential, sharedLock: true);
            if ($meetup->status === 'cancelled') {
                return redirect()->to(MeetupPersonalLink::url($meetup, $guest))
                    ->withErrors(['vote' => 'La sesión está cancelada.']);
            }

            $locked = Poll::query()->lockForUpdate()->findOrFail($poll);
            $slot = MeetupJourney::slotForPoll($meetup, $locked);
            abort_if($slot === null || $guest->player_id === null, 404);

            // El participante se deduce de la invitación. Como en el enlace
            // clásico, cualquier participant_id enviado por el formulario se ignora.
            $participant = $locked->participants()
                ->where('player_id', $guest->player_id)
                ->orderBy('id')
                ->first();
            abort_if($participant === null, 404);

            return $votes->record(
                $request,
                $locked,
                $participant,
                MeetupJourney::phaseUrl($meetup, $guest, 'voting', $slot)
            );
        });
    }

    /**
     * @param  list<array<string, mixed>>  $plays  Las de playsForSelectedSlot().
     * @param  array{token: string, invitation: int, credential: string}  $params
     * @return array{url: string, ids: list<int>|null, at: int, game_ids: list<int>}|null
     */
    private function playedWishlist(Request $request, array $plays, array $params): ?array
    {
        $gameIds = array_values(array_unique(array_map(
            fn (array $play): int => (int) data_get($play, 'game.id'),
            array_filter($plays, fn (array $play): bool => in_array(true, array_column((array) ($play['players'] ?? []), 'is_you'), true)),
        )));

        if ($gameIds === []) {
            return null;
        }

        return [
            ...GameWishlist::props(
                $request->user(),
                route('meetups.public.guest.wishlist.import', $params, false),
                $gameIds,
            ),
            'game_ids' => $gameIds,
        ];
    }

    /** @return array{title: string, text: string} */
    private function waitingReason(MeetupJourney $journey): array
    {
        $slot = $journey->selectedSlot();
        $game = $journey->meetup->has_second_game
            ? ' de la '.mb_strtolower(MeetupPollSlots::name($slot['slot'])) : '';

        if ($slot['state'] === 'pending') {
            return [
                'title' => 'Votación'.$game.' en preparación',
                'text' => 'El organizador está eligiendo los juegos candidatos. Cuando abra la votación aparecerá aquí mismo, en este enlace.',
            ];
        }

        // Confirmó con la votación ya abierta y no ha entrado (no caben más
        // jugadores en algún juego): decide el organizador.
        $poll = $slot['poll'];
        if ($poll !== null && $journey->guest !== null && MeetupPollAttendance::isConfirmed($poll, $journey->guest)) {
            return [
                'title' => 'Votación'.$game.' en marcha',
                'text' => 'Has confirmado cuando la votación ya estaba abierta. El organizador decidirá si te añade; si lo hace, podrás votar aquí mismo.',
            ];
        }

        return [
            'title' => 'Votación'.$game.' en marcha',
            'text' => 'Están votando quienes juegan esta partida. Cuando se cierre podrás ver aquí el resultado.',
        ];
    }

    public function suggestionGame(string $token, int $invitation, string $credential, int $game): JsonResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        abort_if(MeetupGameSuggestions::eligibleSlots($meetup, $guest) === [], 404);

        $game = MeetupGameSuggestions::games($meetup)->whereKey($game)
            ->firstOrFail(['short_description', 'full_description', 'bgg_id', 'bgg_url', 'youtube_url']);

        return response()->json([
            'description' => $game->full_description ?: $game->short_description,
            'bgg_url' => $game->bgg_url ?: ($game->bgg_id ? "https://boardgamegeek.com/boardgame/{$game->bgg_id}" : null),
            'youtube_url' => $game->youtube_url,
        ]);
    }

    /** @return array{responded: int, total: int, turns: list<array{slot: 1|2, confirmed: int, maybe: int}>} */
    private function attendanceProgress(Meetup $meetup): array
    {
        $counts = $meetup->invitations()
            ->toBase()
            ->selectRaw('COUNT(*) as total, COUNT(responded_at) as responded')
            ->selectRaw("SUM(CASE WHEN responded_at IS NOT NULL AND first_game = 'yes' THEN 1 ELSE 0 END) as first_yes")
            ->selectRaw("SUM(CASE WHEN responded_at IS NOT NULL AND first_game = 'maybe' THEN 1 ELSE 0 END) as first_maybe")
            ->selectRaw("SUM(CASE WHEN responded_at IS NOT NULL AND second_game = 'yes' THEN 1 ELSE 0 END) as second_yes")
            ->selectRaw("SUM(CASE WHEN responded_at IS NOT NULL AND second_game = 'maybe' THEN 1 ELSE 0 END) as second_maybe")
            ->firstOrFail();

        $turns = [['slot' => 1, 'confirmed' => (int) $counts->first_yes, 'maybe' => (int) $counts->first_maybe]];
        if ($meetup->has_second_game) {
            $turns[] = ['slot' => 2, 'confirmed' => (int) $counts->second_yes, 'maybe' => (int) $counts->second_maybe];
        }

        return ['responded' => (int) $counts->responded, 'total' => (int) $counts->total, 'turns' => $turns];
    }

    public function saveSuggestions(Request $request, string $token, int $invitation, string $credential, int $slot): RedirectResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        $url = MeetupPersonalLink::url($meetup, $guest);

        try {
            $validated = $request->validate([
                'invitation_id' => ['prohibited'],
                'original_ids' => [$request->headers->has('X-Inertia') ? 'present' : 'sometimes', 'array', 'list'],
                'original_ids.*' => ['integer', 'distinct', 'min:1'],
                'game_ids' => ['present', 'array', 'list'],
                'game_ids.*' => ['integer', 'distinct', 'min:1'],
            ]);
            $ids = array_map('intval', $validated['game_ids']);

            $original = isset($validated['original_ids']) ? array_map('intval', $validated['original_ids']) : null;

            DB::transaction(function () use ($meetup, $guest, $credential, $slot, $ids, $original) {
                $current = Meetup::query()->lockForUpdate()->whereKey($meetup->id)->firstOrFail();
                $guest = $current->invitations()->lockForUpdate()->whereKey($guest->id)->firstOrFail();
                abort_unless(MeetupPersonalLink::matches($current, $guest, $credential), 404);

                $eligible = MeetupGameSuggestions::eligibleSlots($current, $guest);
                $open = MeetupGameSuggestions::openSlots($current, $eligible, lockPolls: true);
                if ($slot === MeetupGameSuggestions::BOTH
                    ? ! MeetupGameSuggestions::proposesForBoth($eligible, $open)
                    : ! in_array($slot, $open, true)) {
                    throw ValidationException::withMessages([
                        'game_ids' => $slot === MeetupGameSuggestions::BOTH
                            ? 'Tus partidas han cambiado. Recarga la página y vuelve a elegir.'
                            : 'Este turno ya no admite propuestas desde tu invitación.',
                    ]);
                }
                $targets = $slot === MeetupGameSuggestions::BOTH ? [1, 2] : [$slot];

                if ($ids !== [] && MeetupGameSuggestions::games($current)->whereIntegerInRaw('id', $ids)->count() !== count($ids)) {
                    throw ValidationException::withMessages([
                        'game_ids' => 'Algún juego ya no está disponible. Actualiza el catálogo y vuelve a intentarlo.',
                    ]);
                }

                sort($ids);
                if ($original !== null) {
                    // Con las dos partidas se compara la lista conjunta que vio el invitado.
                    $saved = $guest->suggestedGames()
                        ->wherePivotIn('meetup_slot', $targets)
                        ->whereIn('games.id', MeetupGameSuggestions::games($current)->select('games.id'))
                        ->pluck('games.id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                    $sameEverywhere = collect($targets)->every(fn (int $target) => $guest->suggestedGames()
                        ->withPivotValue('meetup_slot', $target)
                        ->whereIn('games.id', MeetupGameSuggestions::games($current)->select('games.id'))
                        ->orderBy('games.id')->pluck('games.id')->map(fn ($id) => (int) $id)->all() === $ids);
                    sort($original);

                    if ($sameEverywhere) {
                        return;
                    }

                    if ($saved !== $original) {
                        throw ValidationException::withMessages([
                            'original_ids' => 'Las propuestas de este turno han cambiado. Revisa la selección actual antes de guardar.',
                        ]);
                    }
                }

                foreach ($targets as $target) {
                    $guest->suggestedGames()->withPivotValue('meetup_slot', $target)->sync($ids);
                }
            }, 3);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($url);
        }

        return redirect()->to($url)->with('success', 'Tus propuestas se han guardado.');
    }

    public function respondForGuest(Request $request, string $token, int $invitation, string $credential, MeetupResponseService $service): RedirectResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        // The form cannot select or override a participant.
        $validated = $request->validate([
            'invitation_id' => ['prohibited'],
            'response_version' => [
                $request->headers->has('X-Inertia') ? 'required' : 'sometimes',
                'string',
                'size:64',
            ],
        ], [
            'response_version.required' => 'Actualiza la invitación antes de responder.',
        ]);
        $url = MeetupPersonalLink::url($meetup, $guest);

        try {
            $result = $service->respond($meetup, $guest->id, $credential, $request->only([
                'first_game', 'second_game', 'dinner', 'comment',
            ]), $validated['response_version'] ?? null);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() === 409) {
                return redirect()->to($url)->with('error', 'La sesión ya no admite respuestas.');
            }
            throw $exception;
        }

        // Ha entrado en una votación abierta: su enlace lo lleva a votar.
        return $result['joined'] !== []
            ? redirect()->to($url)->with('success', 'Tu respuesta está guardada. La votación ya está abierta: ya puedes votar.')
            : redirect()->to($url)->with('success', 'Tu respuesta está guardada.');
    }

    // Compatibility for personal links issued before this change (#respuesta=...).
    // The shared URL itself is not a credential.
    public function recover(Request $request, string $token): RedirectResponse
    {
        $meetup = $this->findMeetup($token);
        $validated = $request->validate([
            'credential' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        $guest = $meetup->invitations()
            ->where('response_token_hash', hash('sha256', $validated['credential']))->first();

        if (! $guest) {
            throw ValidationException::withMessages(['credential' => 'El enlace personal no es válido.']);
        }

        return redirect()->to(MeetupPersonalLink::url($meetup, $guest));
    }
}
