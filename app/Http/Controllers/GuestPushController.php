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

        PushSubscriptionRegistrar::store($request, (int) $guest->player_id, PushSubscriptionRegistrar::validate($request));

        return response()->json(['subscribed' => true]);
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

        // Si el móvil también recibe los avisos de una cuenta, los conserva.
        $stillUsed = $subscription?->detach('player_id') ?? false;

        return response()->json(['subscribed' => false, 'still_used' => $stillUsed]);
    }
}
