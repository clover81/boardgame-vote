<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('la aplicación usa el español', function () {
    expect(app()->getLocale())->toBe('es');
});

test('el error de acceso sale en español', function () {
    $user = User::factory()->create();

    $this->from('/login')
        ->post('/login', [
            'email' => $user->email,
            'password' => 'contraseña-equivocada',
        ])
        ->assertSessionHasErrors([
            'email' => 'El correo electrónico o la contraseña no son correctos.',
        ]);
});

test('los errores de validación genéricos salen en español con el nombre del campo', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/games/create')
        ->post('/games', [
            'name' => '',
            'min_players' => 4,
            'max_players' => 2,
        ])
        ->assertSessionHasErrors([
            'name' => 'El campo nombre es obligatorio.',
            'max_players' => 'El campo máximo de jugadores debe ser mayor o igual que 4.',
        ]);
});

test('el correo para restablecer la contraseña sale en español', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $mail = $notification->toMail($user);

        expect($mail->subject)->toBe('Restablece tu contraseña')
            ->and($mail->actionText)->toBe('Restablecer contraseña')
            ->and($mail->introLines[0])->toBe('Recibes este correo porque se ha pedido restablecer la contraseña de tu cuenta.');

        return true;
    });
});
