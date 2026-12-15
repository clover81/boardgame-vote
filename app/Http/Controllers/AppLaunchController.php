<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Punto de arranque de la app instalada en el móvil.
 *
 * El organizador entra en su panel; un invitado sin cuenta vuelve a su
 * enlace personal: el de la quedada de hoy o la próxima a la que está invitado.
 */
class AppLaunchController extends Controller
{
    /** Candidatas leídas por consulta al buscar la quedada que abrir. */
    private const CHUNK = 5;

    public function start(Request $request): RedirectResponse|Response
    {
        if ($request->user() !== null) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('app/start');
    }

    public function guest(Request $request, int $invitation, string $code): RedirectResponse|Response
    {
        $found = self::resolve($invitation, $code);

        if ($found === null) {
            return $request->user() !== null
                ? redirect()->route('dashboard')
                : Inertia::render('app/start', ['expired' => true]);
        }

        [$meetup, $guest] = self::latestFor(...$found);

        return redirect()->to(MeetupPersonalLink::url($meetup, $guest));
    }

    /**
     * La app instalada desde un enlace de avisos no conoce ninguna quedada:
     * con el permiso de notificaciones del móvil (secreto de ese navegador)
     * se busca su jugador y su quedada más reciente.
     */
    public function resume(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $subscription = PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->with('player')
            ->first();
        $player = $subscription?->player;

        if ($player === null || ! $player->is_active || $player->created_by === null) {
            return response()->json(['subscribed' => false, 'url' => null]);
        }

        $latest = self::latestInvitation($player->id, $player->created_by);

        return response()->json([
            'subscribed' => true,
            'name' => $player->name,
            'url' => $latest === null ? null : MeetupPersonalLink::url(...$latest),
        ]);
    }

    public function manifest(int $invitation, string $code): JsonResponse
    {
        abort_if(self::resolve($invitation, $code) === null, 404);

        $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true);
        abort_unless(is_array($manifest), 500);

        unset($manifest['shortcuts']);

        return response()->json([
            ...$manifest,
            // Identidad propia: no se mezcla con la app del organizador.
            'id' => '/app/invitado',
            'start_url' => route('app.guest', ['invitation' => $invitation, 'code' => $code], false),
            'description' => 'Tus quedadas de juegos de mesa: asistencia, votación, resultado y partida.',
        ], 200, [
            'Content-Type' => 'application/manifest+json',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array{Meetup, MeetupInvitation}|null */
    private static function resolve(int $invitation, string $code): ?array
    {
        try {
            return MeetupPersonalLink::findByShortCode($invitation, $code);
        } catch (HttpException|ModelNotFoundException) {
            return null;
        }
    }

    /**
     * La quedada más reciente del mismo organizador a la que está invitado
     * este jugador. Si no hay otra, el enlace original.
     *
     * @return array{Meetup, MeetupInvitation}
     */
    private static function latestFor(Meetup $meetup, MeetupInvitation $guest): array
    {
        if ($guest->player_id === null) {
            return [$meetup, $guest];
        }

        return self::latestInvitation($guest->player_id, $meetup->created_by) ?? [$meetup, $guest];
    }

    /**
     * La quedada que más le sirve al abrir la app: la de hoy; si no, la
     * próxima en la que tiene algo pendiente (confirmar o votar); si no, la
     * próxima; y si no hay ninguna por delante, la última celebrada.
     *
     * Cada criterio lee sus candidatas en bloques pequeños y se detiene en
     * la primera válida: nunca se carga todo el historial, y un límite fijo
     * tampoco puede dejar fuera la buena. «Hoy» depende de la zona horaria
     * de cada quedada, así que la base de datos filtra con un día de margen
     * y el corte exacto se hace después, bloque a bloque.
     *
     * @return array{Meetup, MeetupInvitation}|null
     */
    private static function latestInvitation(int $playerId, int $ownerId): ?array
    {
        $query = fn () => MeetupInvitation::query()
            ->select('meetup_invitations.*')
            ->join('meetups', 'meetups.id', '=', 'meetup_invitations.meetup_id')
            ->where('meetup_invitations.player_id', $playerId)
            ->where('meetups.created_by', $ownerId)
            ->whereIn('meetups.status', ['open', 'closed'])
            ->with('meetup');
        $upcoming = fn () => $query()
            ->where('meetups.starts_on', '>=', now()->subDay()->toDateString())
            ->orderBy('meetups.starts_on')
            ->orderBy('meetups.id');

        $day = fn (MeetupInvitation $guest): string => $guest->meetup->starts_on->toDateString();
        $today = fn (MeetupInvitation $guest): string => now($guest->meetup->timezone ?: 'Europe/Madrid')->toDateString();
        $ahead = fn (MeetupInvitation $guest): bool => $guest->meetup !== null && $day($guest) >= $today($guest);

        // 1. La de hoy.
        $chosen = self::firstMatching(
            $upcoming()->where('meetups.starts_on', '<=', now()->addDay()->toDateString()),
            fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) === $today($guest),
        );

        // 2. La primera con algo pendiente, sea confirmar o votar.
        $chosen ??= collect([self::firstPendingAttendance($upcoming(), $ahead), self::firstPendingVote($upcoming(), $ahead, $playerId)])
            ->filter()
            ->sortBy(fn (MeetupInvitation $guest) => [$day($guest), $guest->meetup_id])
            ->first();

        // 3. La próxima; 4. la última celebrada.
        $chosen ??= self::firstMatching($upcoming(), $ahead)
            ?? self::firstMatching(
                $query()
                    ->where('meetups.starts_on', '<=', now()->addDay()->toDateString())
                    ->orderByDesc('meetups.starts_on')
                    ->orderByDesc('meetups.id'),
                fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) < $today($guest),
            );

        return $chosen === null ? null : [$chosen->meetup, $chosen];
    }

    /**
     * La primera fila, en el orden de la consulta, que cumple la condición.
     * Se lee por bloques y se para en cuanto aparece: lo normal es una sola
     * consulta, y las descartadas nunca ocultan a las siguientes.
     *
     * @param  Builder<MeetupInvitation>  $query
     * @param  Closure(MeetupInvitation): bool  $accept
     */
    private static function firstMatching(Builder $query, Closure $accept): ?MeetupInvitation
    {
        return $query->lazy(self::CHUNK)->first($accept);
    }

    /**
     * Primera quedada por delante con la asistencia sin responder. La base
     * de datos descarta las cerradas, respondidas o con el plazo vencido.
     *
     * @param  Builder<MeetupInvitation>  $upcoming
     * @param  Closure(MeetupInvitation): bool  $ahead
     */
    private static function firstPendingAttendance(Builder $upcoming, Closure $ahead): ?MeetupInvitation
    {
        return self::firstMatching(
            $upcoming
                ->where('meetups.status', 'open')
                ->whereNull('meetup_invitations.responded_at')
                ->where(fn (Builder $q) => $q->whereNull('meetups.response_deadline_at')
                    ->orWhere('meetups.response_deadline_at', '>', now())),
            fn (MeetupInvitation $guest) => $ahead($guest) && $guest->meetup->acceptsResponses(),
        );
    }

    /**
     * Primera quedada por delante con una votación abierta en la que este
     * jugador participa y aún no ha votado. Una sola consulta encuentra las
     * candidatas (votaciones y desempates abiertos sin su voto); el
     * recorrido completo solo confirma, en orden, hasta dar con una.
     *
     * @param  Builder<MeetupInvitation>  $upcoming
     * @param  Closure(MeetupInvitation): bool  $ahead
     */
    private static function firstPendingVote(Builder $upcoming, Closure $ahead, int $playerId): ?MeetupInvitation
    {
        $meetupIds = Poll::query()
            ->from('polls')
            ->leftJoin('polls as original', 'original.id', '=', 'polls.tie_break_for_poll_id')
            ->where('polls.status', 'open')
            ->whereHas('participants', fn (Builder $q) => $q->where('player_id', $playerId)->whereDoesntHave('votes'))
            ->selectRaw('coalesce(original.meetup_id, polls.meetup_id) as meetup')
            ->distinct()
            ->pluck('meetup')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($meetupIds === []) {
            return null;
        }

        return self::firstMatching(
            $upcoming->whereIn('meetups.id', $meetupIds)->where('meetups.skip_voting', false),
            fn (MeetupInvitation $guest) => $ahead($guest)
                && MeetupJourney::forGuest($guest->meetup, $guest)->votePending(),
        );
    }
}
