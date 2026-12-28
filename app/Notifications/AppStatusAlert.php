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
     * @param  list<string>  $stillFailing  Lo ya avisado que sigue sin funcionar.
     */
    public function __construct(
        public readonly array $problems,
        public readonly array $recovered,
        public readonly array $stillFailing = [],
    ) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // «Todo vuelve a funcionar» solo si no queda ningún problema.
        $allClear = $this->problems === [] && $this->stillFailing === [];

        $mail = (new MailMessage)->subject(match (true) {
            $this->problems !== [] => 'Clover: algo no funciona',
            $allClear => 'Clover: todo vuelve a funcionar',
            default => 'Clover: algo vuelve a funcionar',
        });

        if ($this->problems !== []) {
            $mail->greeting('Algo no funciona en Clover')
                ->line('Lo ha detectado la comprobación automática:');

            foreach ($this->problems as $problem) {
                $mail->line('• '.$problem['title'].': '.$problem['summary']);
            }
        } else {
            $mail->greeting($allClear ? 'Todo vuelve a funcionar' : 'Algo vuelve a funcionar');
        }

        if ($this->recovered !== []) {
            $mail->line('Vuelve a funcionar: '.implode(', ', $this->recovered).'.');
        }

        if ($this->stillFailing !== []) {
            $mail->line('Sigue sin funcionar: '.implode(', ', $this->stillFailing).'.');
        }

        return $mail
            ->action('Ver el estado de la app', route('app-status.show'))
            ->line('Solo te avisamos una vez por problema, y otra cuando se soluciona.');
    }
}
