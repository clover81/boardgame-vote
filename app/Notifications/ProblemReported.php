<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Correo al administrador con un aviso de problema nuevo. */
class ProblemReported extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $reporterName,
        public readonly string $message,
        public readonly ?string $page,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Aviso de problema de '.$this->reporterName)
            ->greeting($this->reporterName.' ha avisado de un problema')
            ->line(Str::limit($this->message, 1000));

        if ($this->page !== null) {
            $mail->line('Página: '.$this->page);
        }

        return $mail->action('Ver los avisos', route('problem-reports.create'));
    }
}
