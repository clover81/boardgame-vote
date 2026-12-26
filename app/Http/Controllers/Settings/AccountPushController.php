<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\GroupStatisticsService;
use App\Services\GuestPushSender;
use App\Support\AccountPushDevice;
use App\Support\PushSubscriptionRegistrar;
use App\Support\WelcomePush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notificaciones en el móvil para una cuenta: avisos de sus sesiones y
 * votaciones como organizador y, si la cuenta está ligada a un jugador, las
 * de las sesiones a las que la invitan.
 */
class AccountPushController extends Controller
{
    /** ¿Este móvil ya recibe los avisos de esta cuenta? */
    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        if (! GuestPushSender::enabled()) {
            return response()->json(['subscribed' => false]);
        }

        $user = $request->user();
        $subscription = PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->first();

        if ($subscription === null || $user === null) {
            return response()->json(['subscribed' => false]);
        }

        // Este navegador tiene el móvil ligado a otra cuenta, cuya sesión no
        // se cerró aquí (por ejemplo, caducó). Solo él conoce la dirección de
        // avisos, así que ahora lo usa esta cuenta: deja de avisar a la
        // anterior. El permiso como invitado se conserva, y a esta cuenta no
        // se liga sin que lo active (salvo lo de abajo).
        if ($subscription->user_id !== null && $subscription->user_id !== $user->id
            && ! $subscription->detach('user_id')) {
            return response()->json(['subscribed' => false]);
        }

        // Si este móvil ya recibe los avisos como invitado del jugador de esta
        // cuenta (el suyo o el del organizador), no se vuelve a pedir permiso:
        // se liga también a la cuenta. Salvo que esta cuenta los desactivara
        // aquí: esa decisión se respeta hasta que los vuelva a activar.
        if ($subscription->user_id === null
            && $subscription->account_declined_by !== $user->id
            && $subscription->player_id !== null
            && in_array($subscription->player_id, self::ownPlayerIds($user), true)) {
            // Las condiciones se vuelven a exigir al guardar: el invitado
            // puede haber desactivado sus avisos o la cuenta los suyos.
            PushSubscription::query()->whereKey($subscription->id)
                ->whereNull('user_id')
                ->where('player_id', $subscription->player_id)
                ->where(fn ($query) => $query->whereNull('account_declined_by')
                    ->orWhere('account_declined_by', '!=', $user->id))
                ->update(['user_id' => $user->id]);
            $subscription->refresh();
        }

        if ($subscription->user_id === $user->id) {
            AccountPushDevice::remember($request, $validated['endpoint']);
        }

        return response()->json(['subscribed' => $subscription->user_id === $user->id]);
    }

    /**
     * Jugadores que son esta cuenta: el suyo propio como organizador y el del
     * amigo ligado a la colección de otro.
     *
     * @return list<int>
     */
    public static function ownPlayerIds(User $user): array
    {
        return array_values(array_filter([
            $user->self_player_id,
            app(GroupStatisticsService::class)->linkedPlayer($user)?->id,
        ], fn ($id) => $id !== null));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(GuestPushSender::enabled(), 404);

        $user = $request->user();
        $validated = PushSubscriptionRegistrar::validate($request);
        $device = PushSubscriptionRegistrar::storeForUser($request, (int) $user?->id, $validated);
        AccountPushDevice::remember($request, $validated['endpoint']);

        WelcomePush::send(
            $device,
            $user === null ? [] : self::ownPlayerIds($user),
            'Así te llegarán los avisos de tus sesiones.',
            route('dashboard'),
        );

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

        // Si el móvil también recibe avisos como invitado, los conserva, y
        // recuerda que la cuenta no los quiere para no volver a ligarla sola.
        $subscription?->detach('user_id', ['account_declined_by' => $subscription->user_id]);
        $stillUsed = PushSubscriptionRegistrar::stillUsed($validated['endpoint']);

        return response()->json(['subscribed' => false, 'still_used' => $stillUsed]);
    }
}
