<?php

namespace App\Notifications;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Player;
use App\Services\MeetupGuestNotifier;
use App\Support\GuestNoticeRelevance;
use App\Support\MeetupCalendar;
use App\Support\MeetupPersonalLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Aviso a un invitado cuando la sesión pasa de fase: invitación, votación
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

    /**
     * @param  list<string>  $lines
     * @param  int|null  $calendarInvitationId  Invitación cuyo evento de calendario se adjunta.
     * @param  array{kind: string, invitation: int, poll?: int|null, deadline?: string|null, plays?: array<int, string>, result?: string}|null  $context  Para comprobar al enviar que sigue teniendo sentido.
     */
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
        public readonly ?int $calendarInvitationId = null,
        public readonly ?array $context = null,
    ) {}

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

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // Mientras el aviso esperaba en la cola, el organizador puede haber
    // cambiado el correo, el invitado haberse dado de baja, o la sesión o la
    // votación haber cambiado de modo que el aviso ya no tiene sentido.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === 'mail'
            && $notifiable instanceof AnonymousNotifiable
            && Player::query()->find($this->playerId)?->notifiableEmail() === $this->email
            && GuestNoticeRelevance::stillRelevant($this->context(), $this->playerId, $this->actionUrl);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $calendar = $this->calendar();

        $message = (new MailMessage)
            ->subject($this->subject)
            ->view('emails.meetup-phase', [
                'eyebrow' => $this->eyebrow,
                'heading' => $this->heading,
                'meetupLine' => $this->currentMeetupLine(),
                'lines' => $this->lines,
                'actionLabel' => $this->actionLabel,
                'actionUrl' => $this->actionUrl,
                'unsubscribeUrl' => $this->unsubscribeUrl,
                'calendar' => $calendar === null ? null : [
                    'googleUrl' => $calendar['googleUrl'],
                    'icsUrl' => $calendar['icsUrl'],
                ],
            ])
            ->withSymfonyMessage(function (Email $message): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl.'>');
            });

        if ($calendar !== null) {
            $message->attachData($calendar['ics'], $calendar['filename'], [
                'mime' => 'text/calendar; charset=UTF-8; method=PUBLISH',
            ]);
        }

        return $message;
    }

    /** Con la fecha vigente al enviar, igual que el calendario adjunto. */
    private function currentMeetupLine(): string
    {
        $context = $this->context();
        // En las consultas de disponibilidad el id es de un participante.
        if ($context !== null && str_starts_with($context['kind'], 'availability_')) {
            return $this->meetupLine;
        }

        $meetup = $context === null ? null
            : MeetupInvitation::query()->find($context['invitation'])?->meetup;

        return $meetup instanceof Meetup ? MeetupGuestNotifier::meetupLine($meetup) : $this->meetupLine;
    }

    /**
     * Se genera al enviar, no al encolar, para que lleve la fecha y las horas
     * vigentes aunque el organizador las haya cambiado mientras tanto.
     *
     * @return array{ics: string, filename: string, googleUrl: string, icsUrl: string}|null
     */
    private function calendar(): ?array
    {
        if ($this->calendarInvitationId === null) {
            return null;
        }

        $guest = MeetupInvitation::query()->with('meetup')->find($this->calendarInvitationId);
        $meetup = $guest?->meetup;

        if (! $guest instanceof MeetupInvitation || ! $meetup instanceof Meetup
            || ! in_array($meetup->status, ['open', 'closed'], true)) {
            return null;
        }

        $link = MeetupPersonalLink::shortUrl($meetup, $guest);

        return [
            'ics' => MeetupCalendar::ics($meetup, $link),
            'filename' => MeetupCalendar::filename($meetup),
            'googleUrl' => MeetupCalendar::googleUrl($meetup, $link),
            'icsUrl' => route('meetups.public.guest.calendar', [
                'token' => $meetup->public_token,
                'invitation' => $guest->id,
                'credential' => MeetupPersonalLink::credential($meetup, $guest),
            ]),
        ];
    }
}
