<?php

namespace App\Http\Controllers;

use App\Jobs\SendDevicePush;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use App\Support\PlayerAlertsLink;
use App\Support\PushSubscriptionRegistrar;
use App\Support\UiPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Avisos en el móvil de un jugador sin cuenta: el organizador le comparte un
 * enlace de un solo uso para instalar la app y activar las notificaciones.
 */
class PlayerAlertsController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Organizador
    |--------------------------------------------------------------------------
    */

    public function issue(Request $request, Player $player): RedirectResponse
    {
        $this->authorizeOwner($request, $player);
        abort_unless($player->is_active, 404);

        $token = PlayerAlertsLink::issue($player);

        return redirect()
            ->route('players.show', $player)
            ->with('player_alerts_link', [
                'player_id' => $player->id,
                'token' => $token,
            ])
            ->with('success', 'Enlace de avisos listo para compartir.');
    }

    public function removeDevices(Request $request, Player $player): RedirectResponse
    {
        $this->authorizeOwner($request, $player);

        // Los móviles que también reciben avisos de una cuenta los conservan.
        $player->pushSubscriptions()->get()->each(fn (PushSubscription $subscription) => $subscription->detach('player_id'));

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Avisos quitados de sus móviles.');
    }

    /*
    |--------------------------------------------------------------------------
    | Jugador (enlace público)
    |--------------------------------------------------------------------------
    */

    public function show(Request $request, int $player, string $token): RedirectResponse|Response
    {
        $found = PlayerAlertsLink::find($player, $token);

        // Ya usado o sustituido: la app instalada sigue sabiendo a dónde ir.
        // Con la sesión de organizador iniciada, a su panel, como hace /app.
        if ($found === null) {
            return $request->user() !== null
                ? redirect()->route('dashboard')
                : Inertia::render('app/start', ['alertsLinkUsed' => true]);
        }

        UiPalette::useOwnerPalette($found->created_by);

        return Inertia::render('alerts/show', [
            'player' => [
                'name' => $found->name,
                'color' => $found->color,
            ],
            'organizer' => $found->creator?->name,
            'pushPublicKey' => GuestPushSender::publicKey(),
            'urls' => [
                'subscribe' => route('player-alerts.subscribe', ['player' => $found->id, 'token' => $token]),
            ],
            'appManifest' => route('player-alerts.manifest', ['player' => $found->id, 'token' => $token], false),
        ]);
    }

    public function manifest(int $player, string $token): JsonResponse
    {
        $found = PlayerAlertsLink::find($player, $token);
        abort_if($found === null, 404);

        $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true);
        abort_unless(is_array($manifest), 500);

        unset($manifest['shortcuts']);

        return response()->json([
            ...$manifest,
            // Identidad propia: no se mezcla con la app del organizador.
            'id' => '/app/invitado',
            // Al abrirla instalada vuelve aquí para activar los avisos; una vez
            // activados, la página lleva a su sesión.
            'start_url' => route('player-alerts.show', ['player' => $found->id, 'token' => $token], false),
            'description' => 'Tus sesiones de juegos de mesa: asistencia, votación, resultado y partida.',
        ], 200, [
            'Content-Type' => 'application/manifest+json',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function subscribe(Request $request, int $player, string $token): JsonResponse
    {
        abort_unless(GuestPushSender::enabled(), 404);

        $found = PlayerAlertsLink::find($player, $token);
        abort_if($found === null, 404);

        $validated = PushSubscriptionRegistrar::validate($request);

        $device = DB::transaction(function () use ($request, $found, $token, $validated): ?PushSubscription {
            abort_unless(PlayerAlertsLink::consume($found, $token), 404);

            return PushSubscriptionRegistrar::store($request, $found->id, $validated);
        });

        self::sendWelcome($found, $device);

        return response()->json(['subscribed' => true]);
    }

    /**
     * Primer aviso, para que vea que le llegan. Solo al móvil que se acaba de
     * activar: sus otros móviles ya tenían los avisos.
     */
    public static function sendWelcome(Player $player, ?PushSubscription $device): void
    {
        if ($device === null) {
            return;
        }

        $organizer = $player->creator?->name;

        $push = new SendDevicePush((int) $device->id, [
            'title' => 'Avisos activados',
            'body' => $organizer
                ? "Te avisaremos aquí cuando {$organizer} te invite a una sesión de juegos."
                : 'Te avisaremos aquí cuando te inviten a una sesión de juegos.',
            'url' => route('app.start'),
            'tag' => 'clover-avisos',
        ]);

        DB::afterCommit(fn () => rescue(fn () => dispatch($push)));
    }

    private function authorizeOwner(Request $request, Player $player): void
    {
        abort_unless($player->created_by === (int) $request->user()->id, 403);
    }
}
