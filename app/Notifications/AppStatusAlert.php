<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al administrador cuando algo deja de funcionar o vuelve a
 * funcionar. No va por la cola: se envía en el momento, para que llegue
 * aunque la cola sea justo lo que falla.
 */
class AppStatusAlert extends Notification
{
    /**
     * @param  list<array{title: string, summary: string}>  $problems  Lo que ha dejado de funcionar.
     * @param  list<string>  $recovered  Lo que vuelve a funcionar.
     */
    public function __construct(
        public readonly array $problems,
        public readonly array $recovered,
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->problems !== []
            ? 'Clover: algo no funciona'
            : 'Clover: todo vuelve a funcionar');

        if ($this->problems !== []) {
            $mail->greeting('Algo no funciona en Clover')
                ->line('Lo ha detectado la comprobación automática:');

            foreach ($this->problems as $problem) {
                $mail->line('• '.$problem['title'].': '.$problem['summary']);
            }
        } else {
            $mail->greeting('Todo vuelve a funcionar');
        }

        if ($this->recovered !== []) {
            $mail->line('Vuelve a funcionar: '.implode(', ', $this->recovered).'.');
        }

        return $mail
            ->action('Ver el estado de la app', route('app-status.show'))
            ->line('Solo te avisamos una vez por problema, y otra cuando se soluciona.');
    }
}
