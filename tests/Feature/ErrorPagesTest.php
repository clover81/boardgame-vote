<?php

test('una dirección que no existe muestra la página de error en español', function () {
    $this->get('/no-existe-esta-pagina')
        ->assertNotFound()
        ->assertSee('No encontramos esta página')
        ->assertSee('Ir a Clover')
        ->assertSee('lang="es"', false)
        ->assertDontSee('Not Found');
});

test('un enlace de invitado mal copiado explica qué hacer', function () {
    $this->get('/invitation/abc/guest/1/'.str_repeat('a', 64))
        ->assertNotFound()
        ->assertSee('pídele que te lo reenvíe');
});

test('cada error común tiene su página propia', function (int $code, string $title) {
    expect(view('errors.'.$code)->render())->toContain($title)->toContain('Volver atrás');
})->with([
    [401, 'Necesitas entrar con tu cuenta'],
    [403, 'No tienes acceso a esta página'],
    [419, 'La página ha caducado'],
    [429, 'Vas un poco rápido'],
    [500, 'Algo ha fallado en Clover'],
    [503, 'Clover vuelve enseguida'],
]);
