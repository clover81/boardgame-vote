<?php

namespace App\Jobs;

use App\Services\GuestPushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Notificación a un único móvil, como la bienvenida al activar los avisos:
 * solo debe llegar al que se acaba de activar, no a los demás del jugador.
 */
class SendDevicePush implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param array{title: string, body: string, url: string, tag: string, icon?: string} $payload */
    public function __construct(
        public readonly int $subscriptionId,
        public readonly array $payload,
    ) {}

    public function handle(GuestPushSender $sender): void
    {
        $sender->sendToDevice($this->subscriptionId, $this->payload);
    }
}
