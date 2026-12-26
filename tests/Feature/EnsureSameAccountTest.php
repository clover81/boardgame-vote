<?php

use App\Http\Middleware\EnsureSameAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Player;
use App\Models\User;

/*
 * Las pestañas comparten la sesión. Antes, si en otra pestaña se entraba con
 * otra cuenta, un formulario abierto con la primera guardaba en la segunda
 * (por ejemplo, un jugador nuevo). Ahora cada visita de Inertia lleva la
 * cuenta de su página de origen y, si no coincide, no se ejecuta nada.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->ana = User::factory()->create();
    $this->bea = User::factory()->create();
    $this->version = fn () => app(HandleInertiaRequests::class)->version(request());
    $this->inertia = fn (User $pageAccount) => [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) ($this->version)(),
        'X-Clover-Account' => (string) $pageAccount->id,
        'Referer' => url('/players/create'),
    ];
});

test('un formulario abierto con otra cuenta no guarda y vuelve a su página con un aviso', function () {
    // La pestaña se abrió con Ana, pero la sesión ya es de Bea.
    $this->actingAs($this->bea)
        ->withHeaders(($this->inertia)($this->ana))
        ->post('/players', ['name' => 'Pestaña vieja', 'color' => 'violet'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/players/create'))
        ->assertSessionHas('error', EnsureSameAccount::MESSAGE);

    expect(Player::where('name', 'Pestaña vieja')->exists())->toBeFalse();
});

test('con la misma cuenta todo sigue igual', function () {
    $this->actingAs($this->ana)
        ->withHeaders(($this->inertia)($this->ana))
        ->post('/players', ['name' => 'Nuevo', 'color' => 'violet'])
        ->assertRedirect();

    expect(Player::where('name', 'Nuevo')->value('created_by'))->toBe($this->ana->id);
});

test('al leer una página de otra cuenta se recarga entera con la cuenta actual', function () {
    $this->actingAs($this->bea)
        ->withHeaders(($this->inertia)($this->ana))
        ->get('/players?vista=1')
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/players?vista=1'))
        ->assertSessionMissing('error');
});

test('una precarga al pasar por un enlace no recarga la página', function () {
    $this->actingAs($this->bea)
        ->withHeaders([...($this->inertia)($this->ana), 'Purpose' => 'prefetch'])
        ->get('/players')
        ->assertOk()
        ->assertJsonPath('props.auth.user.id', $this->bea->id);
});

test('sin la cabecera (app antigua o petición normal) no cambia nada', function () {
    $this->actingAs($this->bea)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($this->version)()])
        ->post('/players', ['name' => 'Sin cabecera', 'color' => 'violet'])
        ->assertRedirect();

    // Fuera de Inertia la cabecera no se usa (Me apetece la comprueba aparte).
    $this->flushHeaders()->actingAs($this->bea)
        ->withHeaders(['X-Clover-Account' => (string) $this->ana->id])
        ->post('/players', ['name' => 'Formulario clásico', 'color' => 'violet'])
        ->assertRedirect();

    expect(Player::where('created_by', $this->bea->id)->count())->toBe(2);
});

test('sin sesión decide la autenticación, como siempre', function () {
    $this->withHeaders(($this->inertia)($this->ana))
        ->post('/players', ['name' => 'Sin sesión', 'color' => 'violet'])
        ->assertRedirect(route('login'));

    // Iniciar sesión desde una pestaña que aún mostraba otra cuenta.
    $this->flushHeaders()->withHeaders(($this->inertia)($this->bea))
        ->post('/login', ['email' => $this->ana->email, 'password' => 'password'])
        ->assertRedirect();
    $this->assertAuthenticatedAs($this->ana);
});

test('cerrar sesión desde una pestaña de otra cuenta no cierra la cuenta actual', function () {
    $this->actingAs($this->bea)
        ->withHeaders(($this->inertia)($this->ana))
        ->post('/logout')
        ->assertStatus(409);

    $this->assertAuthenticatedAs($this->bea);
});

test('la vuelta nunca sale de la aplicación', function () {
    $this->actingAs($this->bea)
        ->withHeaders([...($this->inertia)($this->ana), 'Referer' => 'https://otra-web.example/trampa'])
        ->post('/players', ['name' => 'X', 'color' => 'violet'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('dashboard'));
});
