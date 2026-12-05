<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PollVoteReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $pollId,
        public readonly string $pollName,
        public readonly string $playerName,
        public readonly int $completed,
        public readonly int $total,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ready = $this->completed === $this->total;

        return (new MailMessage)
            ->subject($ready
                ? "Ya puedes cerrar: {$this->pollName}"
                : "{$this->playerName} ha votado: {$this->pollName}")
            ->view('emails.poll-vote', [
                'pollName' => $this->pollName,
                'playerName' => $this->playerName,
                'completed' => $this->completed,
                'total' => $this->total,
                'ready' => $ready,
                'pollUrl' => route('polls.show', $this->pollId),
            ]);
    }
}
