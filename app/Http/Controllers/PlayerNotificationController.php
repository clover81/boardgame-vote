<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Services\MeetupGuestNotifier;
use App\Support\UiPalette;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Baja de los avisos por correo desde el enlace firmado de cada aviso.
 * Abrir el enlace solo muestra la confirmación (los clientes de correo a veces
 * abren los enlaces solos); la baja se hace al pulsar el botón.
 */
class PlayerNotificationController extends Controller
{
    public function show(Request $request, Player $player): Response
    {
        UiPalette::useOwnerPalette($player->created_by);

        return Inertia::render('notifications/unsubscribe', [
            'playerName' => $player->name,
            'status' => $this->status($request, $player),
            'confirmUrl' => $request->fullUrl(),
        ]);
    }

    public function destroy(Request $request, Player $player): RedirectResponse
    {
        if ($this->status($request, $player) === 'subscribed') {
            $player->forceFill(['email_unsubscribed_at' => now()])->save();
        }

        return redirect()->to($request->fullUrl());
    }

    /** @return 'subscribed'|'unsubscribed'|'stale' */
    private function status(Request $request, Player $player): string
    {
        // El enlace era de otra dirección: ya no corresponde a este jugador.
        if ($player->contact_email === null || ! hash_equals(
            MeetupGuestNotifier::emailFingerprint($player->contact_email),
            (string) $request->query('email')
        )) {
            return 'stale';
        }

        return $player->email_unsubscribed_at === null ? 'subscribed' : 'unsubscribed';
    }
}
