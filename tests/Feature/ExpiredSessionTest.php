<?php

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // Una petición con el token de una sesión ya caducada.
    Route::middleware('web')->post('/_sesion-caducada', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
});

test('con la sesión caducada se vuelve a la página con un aviso en vez del error 419', function () {
    $this->from('/dashboard')
        ->post('/_sesion-caducada')
        ->assertRedirect('/dashboard')
        ->assertSessionHas('error', 'La sesión había caducado. Vuelve a intentarlo.');
});

test('las peticiones JSON siguen recibiendo el 419', function () {
    $this->postJson('/_sesion-caducada')->assertStatus(419);
});

test('el inicio de sesión recuerda la sesión cuando se marca Recordarme', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])
        ->assertCookie(Auth::guard()->getRecallerName());
});
