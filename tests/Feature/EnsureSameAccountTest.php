<?php

use App\Http\Middleware\EnsureSameAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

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

    // Un formulario clásico, sin cabecera, tampoco.
    $this->flushHeaders()->actingAs($this->bea)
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

test('la vuelta nunca sale de la aplicación: mismo protocolo, dominio y puerto', function (string $referer) {
    $this->actingAs($this->bea)
        ->withHeaders([...($this->inertia)($this->ana), 'Referer' => $referer])
        ->post('/players', ['name' => 'X', 'color' => 'violet'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('dashboard'));
})->with([
    'otro dominio' => fn () => 'https://otra-web.example/trampa',
    'mismo dominio, otro puerto' => fn () => preg_replace('#^(https?://[^/:]+)(:\d+)?#', '$1:8999', url('/players')),
    'mismo dominio, otro protocolo' => fn () => preg_replace('#^https?#', str_starts_with(url('/'), 'https') ? 'http' : 'https', url('/players')),
    'dominio que empieza igual' => fn () => url('/').'.otra-web.example/players',
    'con usuario delante' => fn () => preg_replace('#^(https?://)#', '$1trampa@', url('/players')),
]);

/*
 * Peticiones fetch (avisos de la cuenta, «Me apetece jugar»): también llevan
 * la cuenta de la página y reciben un 409 en JSON, sin ejecutar nada.
 */
describe('fetch con la cuenta de la página', function () {
    beforeEach(function () {
        $keys = VAPID::createVapidKeys();
        config([
            'mail.guest_notifications' => true,
            'services.webpush.public_key' => $keys['publicKey'],
            'services.webpush.private_key' => $keys['privateKey'],
        ]);
        Queue::fake();
        $this->endpoint = 'https://fcm.googleapis.com/fcm/send/movil-compartido';
        $this->browser = [
            'endpoint' => $this->endpoint,
            'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'AuthSecret'],
        ];
        $this->devices = fn () => PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($this->endpoint));
    });

    test('activar los avisos con otra cuenta en la sesión no los liga a la nueva', function () {
        $this->actingAs($this->bea)
            ->withHeaders(['X-Clover-Account' => (string) $this->ana->id])
            ->postJson('/settings/push', $this->browser)
            ->assertStatus(409)
            ->assertJson(['reason' => EnsureSameAccount::REASON, 'message' => EnsureSameAccount::MESSAGE]);

        expect(($this->devices)()->exists())->toBeFalse();
    });

    test('desactivarlos con otra cuenta en la sesión no toca los de la nueva', function () {
        $this->actingAs($this->bea)->postJson('/settings/push', $this->browser)->assertOk();

        $this->withHeaders(['X-Clover-Account' => (string) $this->ana->id])
            ->deleteJson('/settings/push', ['endpoint' => $this->endpoint])
            ->assertStatus(409);

        expect(($this->devices)()->value('user_id'))->toBe($this->bea->id);
    });

    test('con la cuenta correcta o sin cabecera (app antigua) funcionan igual', function () {
        $this->actingAs($this->bea)
            ->withHeaders(['X-Clover-Account' => (string) $this->bea->id])
            ->postJson('/settings/push', $this->browser)
            ->assertOk();
        $this->flushHeaders()
            ->postJson('/settings/push/status', ['endpoint' => $this->endpoint])
            ->assertOk()
            ->assertJson(['subscribed' => true]);
    });
});
