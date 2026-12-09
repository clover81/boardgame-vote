<?php

namespace App\Notifications;

use App\Models\Player;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Aviso a un invitado cuando la quedada pasa de fase: invitación, votación
 * abierta, resultado, partida registrada o cancelación. Lleva su enlace
 * personal para entrar directamente y un enlace para darse de baja.
 *
 * Se envía a una dirección suelta (el contacto del jugador), no a un usuario.
 */
class MeetupPhaseChanged extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public static function enabled(): bool
    {
        return (bool) config('mail.guest_notifications')
            && ! in_array(config('mail.default'), [null, 'log', 'array'], true);
    }

    /** @param list<string> $lines */
    public function __construct(
        public readonly int $playerId,
        public readonly string $email,
        public readonly string $subject,
        public readonly string $eyebrow,
        public readonly string $heading,
        public readonly string $meetupLine,
        public readonly array $lines,
        public readonly string $actionLabel,
        public readonly string $actionUrl,
        public readonly string $unsubscribeUrl,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // El organizador puede haber cambiado el correo, o el invitado haberse
    // dado de baja, mientras el aviso esperaba en la cola.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === 'mail'
            && $notifiable instanceof AnonymousNotifiable
            && Player::query()->find($this->playerId)?->notifiableEmail() === $this->email;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->view('emails.meetup-phase', [
                'eyebrow' => $this->eyebrow,
                'heading' => $this->heading,
                'meetupLine' => $this->meetupLine,
                'lines' => $this->lines,
                'actionLabel' => $this->actionLabel,
                'actionUrl' => $this->actionUrl,
                'unsubscribeUrl' => $this->unsubscribeUrl,
            ])
            ->withSymfonyMessage(function (Email $message): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl.'>');
            });
    }
}
