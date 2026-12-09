<?php

namespace App\Jobs;

use App\Notifications\MeetupPhaseChanged;
use App\Services\GuestPushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;

/**
 * Notificación en el móvil de un invitado. Si no llega a ningún móvil (app
 * desinstalada, permiso retirado...), se manda el correo en su lugar.
 */
class SendGuestPush implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param array{title: string, body: string, url: string, tag: string} $payload */
    public function __construct(
        public readonly int $playerId,
        public readonly array $payload,
        public readonly ?MeetupPhaseChanged $fallback = null,
    ) {}

    public function handle(GuestPushSender $sender): void
    {
        if ($sender->send($this->playerId, $this->payload)) {
            return;
        }

        if ($this->fallback !== null && MeetupPhaseChanged::enabled()) {
            Notification::route('mail', $this->fallback->email)->notify($this->fallback);
        }
    }
}
