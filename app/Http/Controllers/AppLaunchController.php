<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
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

    /** Quedadas próximas que se examinan como mucho al abrir la app. */
    private const UPCOMING_LIMIT = 20;

    /**
     * La quedada que más le sirve al abrir la app: la de hoy; si no, la
     * próxima en la que tiene algo pendiente (confirmar o votar); si no, la
     * próxima; y si no hay ninguna por delante, la última celebrada.
     *
     * Solo se leen las próximas (y una de las pasadas si no hay próximas),
     * nunca todo el historial. «Hoy» depende de la zona horaria de cada
     * quedada, así que la base de datos filtra con un día de margen y el
     * corte exacto se hace después.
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

        $day = fn (MeetupInvitation $guest): string => $guest->meetup->starts_on->toDateString();
        $today = fn (MeetupInvitation $guest): string => now($guest->meetup->timezone ?: 'Europe/Madrid')->toDateString();

        $upcoming = $query()
            ->where('meetups.starts_on', '>=', now()->subDay()->toDateString())
            ->orderBy('meetups.starts_on')
            ->orderBy('meetups.id')
            ->limit(self::UPCOMING_LIMIT)
            ->get()
            ->filter(fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) >= $today($guest));

        $chosen = $upcoming->first(fn (MeetupInvitation $guest) => $day($guest) === $today($guest))
            ?? $upcoming->first(fn (MeetupInvitation $guest) => self::hasPendingAction($guest))
            ?? $upcoming->first()
            ?? $query()
                ->where('meetups.starts_on', '<=', now()->addDay()->toDateString())
                ->orderByDesc('meetups.starts_on')
                ->orderByDesc('meetups.id')
                ->limit(3)
                ->get()
                ->first(fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) < $today($guest));

        return $chosen === null ? null : [$chosen->meetup, $chosen];
    }

    private static function hasPendingAction(MeetupInvitation $guest): bool
    {
        if ($guest->meetup->acceptsResponses() && $guest->responded_at === null) {
            return true;
        }

        // Sin votaciones abiertas no hace falta montar el recorrido entero.
        if (! $guest->meetup->polls()->where('status', 'open')->exists()
            && ! Poll::query()->where('status', 'open')
                ->whereHas('originalPoll', fn ($q) => $q->where('meetup_id', $guest->meetup->id))
                ->exists()) {
            return false;
        }

        return MeetupJourney::forGuest($guest->meetup, $guest)->votePending();
    }
}
