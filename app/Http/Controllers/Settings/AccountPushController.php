<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use App\Support\PushSubscriptionRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notificaciones en el móvil para una cuenta: avisos de sus quedadas y
 * votaciones como organizador y, si la cuenta está ligada a un jugador, las
 * de las quedadas a las que la invitan.
 */
class AccountPushController extends Controller
{
    /** ¿Este móvil ya recibe los avisos de esta cuenta? */
    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $subscribed = GuestPushSender::enabled() && PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->where('user_id', $request->user()?->id)
            ->exists();

        return response()->json(['subscribed' => $subscribed]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(GuestPushSender::enabled(), 404);

        PushSubscriptionRegistrar::storeForUser($request, (int) $request->user()?->id, PushSubscriptionRegistrar::validate($request));

        return response()->json(['subscribed' => true]);
    }

    /** Manda una notificación de prueba a este móvil y dice si llegó. */
    public function test(Request $request, GuestPushSender $sender): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $subscription = PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->where('user_id', $request->user()?->id)
            ->first();

        if ($subscription === null) {
            return response()->json([
                'delivered' => false,
                'reason' => 'Este móvil no tiene activadas las notificaciones de tu cuenta.',
            ]);
        }

        $reason = $sender->test($subscription);

        return response()->json(['delivered' => $reason === null, 'reason' => $reason]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $subscription = PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->where('user_id', $request->user()?->id)
            ->first();

        // Si el móvil también recibe avisos como invitado, los conserva.
        $stillUsed = $subscription?->detach('user_id') ?? false;

        return response()->json(['subscribed' => false, 'still_used' => $stillUsed]);
    }
}
