<?php

namespace App\Jobs;

use App\Notifications\MeetupPhaseChanged;
use App\Services\GuestPushSender;
use App\Support\GuestNoticeRelevance;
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

    /**
     * @param  array{title: string, body: string, url: string, tag: string, icon?: string}  $payload
     * @param  array{kind: string, invitation: int, poll?: int|null, deadline?: string|null, plays?: array<int, string>, result?: string}|null  $context  Para comprobar al enviar que sigue teniendo sentido.
     */
    public function __construct(
        public readonly int $playerId,
        public readonly array $payload,
        public readonly ?MeetupPhaseChanged $fallback = null,
        public readonly ?array $context = null,
    ) {}

    public function handle(GuestPushSender $sender): void
    {
        // La sesión o la votación pueden haber cambiado mientras esperaba:
        // si el aviso ya no tiene sentido, no sale ni al móvil ni por correo.
        if (! GuestNoticeRelevance::stillRelevant($this->context(), $this->playerId, $this->payload['url'])) {
            return;
        }

        if ($sender->send($this->playerId, $this->payload)) {
            return;
        }

        if ($this->fallback !== null && MeetupPhaseChanged::enabled()) {
            Notification::route('mail', $this->fallback->email)->notify($this->fallback);
        }
    }

    /**
     * Un aviso encolado antes de existir $context se deserializa sin esa
     * propiedad, y leerla directamente lanzaría un error: ?? lo tolera.
     *
     * @return array{kind: string, invitation: int, poll?: int|null, deadline?: string|null, plays?: array<int, string>, result?: string}|null
     */
    private function context(): ?array
    {
        return $this->context ?? null;
    }
}
