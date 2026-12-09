<?php

namespace App\Notifications;

use App\Models\Poll;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al organizador: venció el plazo de su votación y nadie ha completado
 * el voto, así que sigue abierta a la espera de que decida.
 */
class PollDeadlinePassedWithoutVotes extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $pollId,
        public readonly string $pollName,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // Si mientras tanto alguien votó o la cerró, el aviso ya no tiene sentido.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === 'mail'
            && $notifiable instanceof User
            && MeetupPhaseChanged::enabled()
            && Poll::query()->whereKey($this->pollId)
                ->where('created_by', $notifiable->getKey())
                ->where('status', 'open')
                ->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Clover · Nadie ha votado en {$this->pollName}")
            ->view('emails.meetup-phase', [
                'eyebrow' => '⏰ PLAZO VENCIDO',
                'heading' => 'Nadie ha completado su voto',
                'meetupLine' => $this->pollName,
                'lines' => [
                    'Ha vencido el plazo, pero no se puede cerrar sin ningún voto, así que sigue abierta.',
                    'Puedes poner un plazo nuevo, avisar al grupo o cerrarla cuando haya votos.',
                ],
                'actionLabel' => 'Ver la votación',
                'actionUrl' => route('polls.show', $this->pollId),
                'unsubscribeUrl' => null,
            ]);
    }
}
