<?php

namespace App\Notifications;

use App\Models\Meetup;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetupResponseReceived extends Notification implements ShouldBeEncrypted, ShouldQueue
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
        return (bool) config('mail.meetup_notifications')
            && ! in_array(config('mail.default'), [null, 'log', 'array'], true);
    }

    // La preferencia puede haber cambiado mientras esperaba en la cola.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $channel === 'mail'
            && $notifiable instanceof User
            && self::enabled()
            && Meetup::query()
                ->whereKey($this->meetupId)
                ->where('created_by', $notifiable->getKey())
                ->where('notify_by_email', true)
                ->where('status', '!=', 'cancelled')
                ->exists();
    }

    /** @param list<array{label: string, answer: string|null}> $activities */
    public function __construct(
        public readonly int $meetupId,
        public readonly string $meetupName,
        public readonly string $meetupDate,
        public readonly string $playerName,
        public readonly bool $updated,
        public readonly array $activities,
        public readonly ?string $comment,
        public readonly int $completed,
        public readonly int $total,
        // «la votación de la primera partida» si se le ha añadido para votar.
        public readonly ?string $joinedPoll = null,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->updated
                ? 'Clover · Asistencia modificada'
                : 'Clover · Nueva confirmación de asistencia')
            ->view('emails.meetup-response', [
                'meetupName' => $this->meetupName,
                'meetupDate' => $this->meetupDate,
                'playerName' => $this->playerName,
                'updated' => $this->updated,
                'activities' => $this->activities,
                'comment' => $this->comment,
                'completed' => $this->completed,
                'total' => $this->total,
                'joinedPoll' => $this->joinedPoll,
                'meetupUrl' => route('meetups.show', $this->meetupId),
            ]);
    }
}
