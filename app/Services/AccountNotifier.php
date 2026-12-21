<?php

namespace App\Services;

use App\Jobs\SendAccountPush;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Avisos a una cuenta (normalmente, al organizador). Si activó las
 * notificaciones en algún móvil, le llega ahí; el correo queda como respaldo
 * por si no llega a ninguno. Sin móviles, se envía el correo como siempre.
 */
class AccountNotifier
{
    /** @param array{title: string, body: string, url: string, tag: string, icon?: string} $payload */
    public static function send(?User $user, array $payload, ?Notification $mail): void
    {
        if ($user === null) {
            return;
        }

        if (GuestPushSender::userHasDevices((int) $user->id)) {
            dispatch(new SendAccountPush((int) $user->id, $payload, $mail));

            return;
        }

        if ($mail !== null) {
            $user->notify($mail);
        }
    }
}
