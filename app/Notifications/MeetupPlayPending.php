<?php

namespace App\Notifications;

use App\Models\Meetup;
use App\Models\User;
use App\Support\MeetupPlayReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al organizador el día después de la sesión: falta registrar lo que
 * se jugó. Respaldo por correo del aviso en el móvil.
 */
class MeetupPlayPending extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $meetupId) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // Si mientras tanto la registró, el aviso ya no tiene sentido.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === 'mail'
            && $notifiable instanceof User
            && MeetupPhaseChanged::enabled()
            && $this->content($notifiable) !== null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->content($notifiable);
        $meetup = Meetup::query()->findOrFail($this->meetupId);

        return (new MailMessage)
            ->subject("Clover · Falta registrar {$meetup->name}")
            ->view('emails.meetup-phase', [
                'eyebrow' => '🏆 ¿QUIÉN GANÓ?',
                'heading' => $content['title'] ?? "¿Cómo fue {$meetup->name}?",
                'meetupLine' => $meetup->name,
                'lines' => [
                    $content['body'] ?? 'Falta registrar a qué jugasteis.',
                    'Así los invitados ven el resultado y queda en las estadísticas.',
                ],
                'actionLabel' => 'Registrar partida',
                'actionUrl' => $content['url'] ?? route('meetups.show', $meetup->id),
                'unsubscribeUrl' => null,
            ]);
    }

    /** @return array{title: string, body: string, url: string}|null */
    private function content(object $notifiable): ?array
    {
        $meetup = Meetup::query()->find($this->meetupId);

        return $meetup !== null && $notifiable instanceof User && (int) $meetup->created_by === (int) $notifiable->getKey()
            ? MeetupPlayReminder::content($meetup)
            : null;
    }
}
