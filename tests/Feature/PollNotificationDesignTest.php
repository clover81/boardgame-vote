<?php

use App\Models\User;
use App\Notifications\PollVoteReceived;

test('el correo de votacion muestra el progreso y enlaza al panel privado', function () {
    $notification = new PollVoteReceived(
        15,
        'Mari partida',
        'Miki',
        3,
        5,
    );

    $mail = $notification->toMail(User::factory()->make());

    $html = view($mail->view, $mail->viewData)->render();

    expect($mail->subject)
        ->toBe('Miki ha votado: Mari partida');

    expect($html)
        ->toContain('Votaciones · Clover')
        ->toContain('¡Miki ha votado!')
        ->toContain('Mari partida')
        ->toContain('60%')
        ->toContain('Quedan 2 jugadores por votar.')
        ->toContain(route('polls.show', 15))
        ->not->toContain('¡Todos han votado!');
});

test('el ultimo voto muestra el aviso especial de cierre', function () {
    $notification = new PollVoteReceived(
        15,
        'Mari partida',
        'Miki',
        5,
        5,
    );

    $mail = $notification->toMail(User::factory()->make());

    $html = view($mail->view, $mail->viewData)->render();

    expect($mail->subject)
        ->toBe('Ya puedes cerrar: Mari partida');

    expect($html)
        ->toContain('¡Ya habéis votado todos!')
        ->toContain('100%')
        ->toContain('¡Todos han votado!')
        ->toContain('Ir a cerrar la votación')
        ->not->toContain('jugadores por votar.');
});

test('el correo protege los nombres frente a contenido html', function () {
    $notification = new PollVoteReceived(
        15,
        '<script>alert(1)</script>',
        '<b>Miki</b>',
        4,
        5,
    );

    $mail = $notification->toMail(User::factory()->make());

    $html = view($mail->view, $mail->viewData)->render();

    expect($html)
        ->toContain('&lt;script&gt;')
        ->toContain('&lt;b&gt;Miki&lt;/b&gt;')
        ->toContain('Queda 1 jugador por votar.')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<b>Miki</b>');
});
