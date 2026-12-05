<?php

test('el formulario de registro público no está disponible', function () {
    $this->get('/register')->assertNotFound();
});

test('una solicitud de registro público no puede crear una cuenta', function () {
    $payload = [
        'name' => 'Alejandro',
        'email' => 'registro@example.test',
        'password' => 'Password-12345!',
        'password_confirmation' => 'Password-12345!',
        'ui_palette' => 'original',
    ];

    $this->post('/register', $payload)->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
});
