<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Valida el permiso de notificaciones que manda el navegador y lo deja
 * ligado a un jugador (invitado) o a una cuenta. Si ese móvil ya estaba
 * registrado, conserva el otro uso: un móvil puede servir para los dos.
 */
class PushSubscriptionRegistrar
{
    /** @return array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null} */
    public static function validate(Request $request): array
    {
        /** @var array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null} $validated */
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ]);

        if (! GuestPushSender::allowedEndpoint($validated['endpoint'])) {
            throw ValidationException::withMessages([
                'endpoint' => 'Este navegador no admite notificaciones.',
            ]);
        }

        return $validated;
    }

    /**
     * Liga el móvil al jugador. Al activarlo con un toque se lo queda este
     * jugador aunque antes avisara a otro (móvil compartido). Al
     * re-sincronizarlo sin que nadie toque nada ($resync) solo se refrescan
     * las claves si ya avisa a este jugador: nunca se liga de nuevo, porque
     * el permiso del navegador puede seguir vivo para la cuenta después de
     * que el invitado desactivara sus avisos. Si no es suyo devuelve null.
     *
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null}  $validated
     */
    public static function store(Request $request, int $playerId, array $validated, bool $resync = false): ?PushSubscription
    {
        if ($resync) {
            // Solo una actualización condicionada al dueño vigente: si entre
            // tanto el invitado los desactivó (o el móvil pasó a otro
            // jugador o se borró), no se cambia nada. Nunca se crea ni se
            // reasigna la fila.
            $hash = PushSubscription::hashEndpoint($validated['endpoint']);
            $updated = PushSubscription::query()
                ->where('endpoint_hash', $hash)
                ->where('player_id', $playerId)
                ->update(self::keys($request, $validated));

            return $updated === 0 ? null : PushSubscription::query()
                ->where('endpoint_hash', $hash)
                ->where('player_id', $playerId)
                ->first();
        }

        return self::save($request, ['player_id' => $playerId], $validated);
    }

    /** ¿Sigue este móvil recibiendo avisos de alguien (invitado o cuenta)? */
    public static function stillUsed(string $endpoint): bool
    {
        return PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))
            ->exists();
    }

    /** @param array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null} $validated */
    public static function storeForUser(Request $request, int $userId, array $validated): PushSubscription
    {
        // Activarlos de nuevo anula una desactivación anterior.
        return self::save($request, ['user_id' => $userId, 'account_declined_by' => null], $validated);
    }

    /**
     * @param  array{player_id: int}|array{user_id: int, account_declined_by: null}  $owner
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null}  $validated
     */
    private static function save(Request $request, array $owner, array $validated): PushSubscription
    {
        $hash = PushSubscription::hashEndpoint($validated['endpoint']);
        $values = [...$owner, ...self::keys($request, $validated)];

        // En una sola sentencia sobre el índice único: si a la vez se borra
        // la fila (al cerrar sesión o quitar el otro uso), se vuelve a crear
        // en lugar de actualizar una fila que ya no existe.
        PushSubscription::query()->upsert(
            [['endpoint_hash' => $hash, ...$values]],
            ['endpoint_hash'],
            array_keys($values),
        );

        return PushSubscription::query()->where('endpoint_hash', $hash)->firstOrFail();
    }

    /**
     * Las claves del navegador, sin dueño.
     *
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null}  $validated
     * @return array{endpoint: string, public_key: string, auth_token: string, content_encoding: string, user_agent: string}
     */
    private static function keys(Request $request, array $validated): array
    {
        return [
            'endpoint' => $validated['endpoint'],
            'public_key' => $validated['keys']['p256dh'],
            'auth_token' => $validated['keys']['auth'],
            'content_encoding' => $validated['contentEncoding'] ?? 'aes128gcm',
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ];
    }
}
