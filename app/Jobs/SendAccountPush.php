<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\GuestPushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Notificación en los móviles de una cuenta. Si no llega a ninguno (app
 * desinstalada, permiso retirado...), se manda el correo en su lugar.
 */
class SendAccountPush implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param array{title: string, body: string, url: string, tag: string, icon?: string} $payload */
    public function __construct(
        public readonly int $userId,
        public readonly array $payload,
        public readonly ?Notification $fallback = null,
    ) {}

    public function handle(GuestPushSender $sender): void
    {
        if ($sender->sendToUser($this->userId, $this->payload)) {
            return;
        }

        if ($this->fallback !== null) {
            User::query()->find($this->userId)?->notify($this->fallback);
        }
    }
}
