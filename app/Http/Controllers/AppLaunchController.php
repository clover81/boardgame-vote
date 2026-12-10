<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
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
 * enlace personal (el de la quedada más reciente a la que está invitado).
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

        $latest = MeetupInvitation::query()
            ->select('meetup_invitations.*')
            ->join('meetups', 'meetups.id', '=', 'meetup_invitations.meetup_id')
            ->where('meetup_invitations.player_id', $guest->player_id)
            ->where('meetups.created_by', $meetup->created_by)
            ->whereIn('meetups.status', ['open', 'closed'])
            ->orderByDesc('meetups.starts_on')
            ->orderByDesc('meetups.id')
            ->with('meetup')
            ->first();

        if ($latest === null || $latest->meetup === null) {
            return [$meetup, $guest];
        }

        return [$latest->meetup, $latest];
    }
}
