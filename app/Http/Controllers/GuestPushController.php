<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use App\Support\MeetupPersonalLink;
use App\Support\PushSubscriptionRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Activa o desactiva las notificaciones en el móvil desde el enlace personal
 * del invitado. El permiso queda ligado a su jugador.
 */
class GuestPushController extends Controller
{
    public function store(Request $request, string $token, int $invitation, string $credential): JsonResponse
    {
        [, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        abort_unless(GuestPushSender::enabled() && $guest->player_id !== null, 404);

        // Al abrir el enlace, el navegador re-sincroniza su permiso: solo
        // refresca el de este invitado, nunca lo liga sin un toque.
        $saved = PushSubscriptionRegistrar::store(
            $request,
            (int) $guest->player_id,
            PushSubscriptionRegistrar::validate($request),
            resync: $request->boolean('resync'),
        );

        // Al activarlos con un toque, el primer aviso: si tiene algo
        // pendiente, el recordatorio; si no, la bienvenida.
        if (! $request->boolean('resync')) {
            $guest->loadMissing('player.creator');
            PlayerAlertsController::sendWelcome($guest->player, $saved);
        }

        return response()->json(['subscribed' => $saved !== null]);
    }

    public function destroy(Request $request, string $token, int $invitation, string $credential): JsonResponse
    {
        [, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $subscription = PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->where('player_id', $guest->player_id)
            ->first();

        // Si el móvil también recibe los avisos de una cuenta (o de otro
        // jugador), los conserva: el navegador no debe retirar el permiso.
        $subscription?->detach('player_id');
        $stillUsed = PushSubscriptionRegistrar::stillUsed($validated['endpoint']);

        return response()->json(['subscribed' => false, 'still_used' => $stillUsed]);
    }
}
