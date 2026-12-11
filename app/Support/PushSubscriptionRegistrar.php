<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Valida el permiso de notificaciones que manda el navegador y lo deja
 * ligado a un jugador. Si ese móvil ya estaba registrado, pasa a este.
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

    /** @param array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string|null} $validated */
    public static function store(Request $request, int $playerId, array $validated): PushSubscription
    {
        return PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($validated['endpoint'])],
            [
                'player_id' => $playerId,
                'endpoint' => $validated['endpoint'],
                'public_key' => $validated['keys']['p256dh'],
                'auth_token' => $validated['keys']['auth'],
                'content_encoding' => $validated['contentEncoding'] ?? 'aes128gcm',
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ],
        );
    }
}
