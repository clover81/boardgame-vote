<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\GuestPushSender;
use App\Support\MeetupPersonalLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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

        // Si el móvil ya estaba registrado (p. ej. con otro jugador), pasa a este.
        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($validated['endpoint'])],
            [
                'player_id' => $guest->player_id,
                'endpoint' => $validated['endpoint'],
                'public_key' => $validated['keys']['p256dh'],
                'auth_token' => $validated['keys']['auth'],
                'content_encoding' => $validated['contentEncoding'] ?? 'aes128gcm',
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ],
        );

        return response()->json(['subscribed' => true]);
    }

    public function destroy(Request $request, string $token, int $invitation, string $credential): JsonResponse
    {
        [, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))
            ->where('player_id', $guest->player_id)
            ->delete();

        return response()->json(['subscribed' => false]);
    }
}
