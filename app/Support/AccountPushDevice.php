<?php

namespace App\Support;

use App\Models\PushSubscription;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/**
 * Los avisos de una cuenta van ligados a un móvil, no a una sesión: al
 * cerrar sesión se seguirían recibiendo los de la cuenta anterior. Cada
 * sesión recuerda qué móviles ha comprobado o activado para la cuenta y,
 * al cerrarla, los desliga solo a ellos.
 *
 * El permiso como invitado (player_id) es independiente y se conserva, y
 * cerrar sesión no cuenta como rechazo: al volver a entrar con la misma
 * cuenta, AccountPushController::status puede ligarlo de nuevo si el móvil
 * avisa al jugador de esa cuenta.
 *
 * Si la sesión caduca sin cerrarla, el móvil sigue avisando a esa cuenta
 * hasta que otra cuenta se identifica en ese navegador: entonces status lo
 * desliga de la anterior. El deslinde se aplica en la base con condición
 * (PushSubscription::detach), no según lo leído, para no deshacer lo que
 * otra petición haya ligado entretanto.
 */
final class AccountPushDevice
{
    public const SESSION_KEY = 'account_push_endpoints';

    public const LOGOUT_FIELD = 'push_endpoint';

    public static function remember(Request $request, string $endpoint): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $hashes = self::rememberedHashes($request);
        $hash = PushSubscription::hashEndpoint($endpoint);

        if (! in_array($hash, $hashes, true)) {
            // Una sesión rara vez ve más de un móvil; el tope evita que crezca.
            $request->session()->put(self::SESSION_KEY, array_slice([...$hashes, $hash], -5));
        }
    }

    public static function detachOnLogout(Logout $event): void
    {
        $user = $event->user;
        $request = request();
        $hashes = $request->hasSession() ? self::rememberedHashes($request) : [];

        // El navegador también envía la dirección de este móvil al salir, por
        // si la sesión no llegó a verla (por ejemplo, un inicio de sesión
        // reciente sin pasar por Inicio ni Ajustes).
        $endpoint = $request->input(self::LOGOUT_FIELD);
        if (is_string($endpoint) && $endpoint !== '' && strlen($endpoint) <= 2000) {
            $hashes[] = PushSubscription::hashEndpoint($endpoint);
        }

        if ($hashes === []) {
            return;
        }

        PushSubscription::query()
            ->whereIn('endpoint_hash', array_unique($hashes))
            ->where('user_id', $user->getAuthIdentifier())
            ->get()
            ->each(fn (PushSubscription $subscription) => $subscription->detach('user_id'));
    }

    /** @return list<string> */
    private static function rememberedHashes(Request $request): array
    {
        $hashes = $request->session()->get(self::SESSION_KEY, []);

        return is_array($hashes) ? array_values(array_filter($hashes, 'is_string')) : [];
    }
}
