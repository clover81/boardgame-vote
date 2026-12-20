<?php

use App\Jobs\SendDevicePush;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use App\Support\PlayerAlertsLink;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    $this->withoutVite();
    $keys = VAPID::createVapidKeys();
    config([
        'mail.guest_notifications' => true,
        'mail.default' => 'smtp',
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
        'services.webpush.subject' => 'https://example.com',
    ]);
    Notification::fake();
    Queue::fake();

    $this->owner = User::factory()->create(['name' => 'Alejandro']);
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);

    $this->subscription = fn (string $endpoint = 'https://fcm.googleapis.com/fcm/send/ana-phone') => [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'AuthSecret'],
        'contentEncoding' => 'aes128gcm',
    ];
    $this->issue = function (): string {
        $this->actingAs($this->owner)
            ->post(route('players.alerts.issue', $this->ana))
            ->assertRedirect(route('players.show', $this->ana));

        $token = session('player_alerts_link')['token'];
        auth()->logout();

        return $token;
    };
    $this->alertsUrl = fn (string $token, string $name = 'player-alerts.show') => route($name, ['player' => $this->ana->id, 'token' => $token]);
});

test('el organizador genera un enlace de avisos y lo ve una sola vez en la ficha', function () {
    $this->actingAs($this->owner)
        ->post(route('players.alerts.issue', $this->ana))
        ->assertSessionHas('player_alerts_link');

    $this->actingAs($this->owner)
        ->get(route('players.show', $this->ana))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alerts.enabled', true)
            ->where('alerts.pending', true)
            ->where('alerts.devices', 0)
            ->where('alerts.url', fn ($url) => str_contains((string) $url, "/avisos/{$this->ana->id}/")));

    $this->actingAs($this->owner)
        ->get(route('players.show', $this->ana))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alerts.pending', true)
            ->where('alerts.url', null));

    expect($this->ana->fresh()->alerts_token_hash)->toHaveLength(64)
        ->and($this->ana->fresh()->toArray())->not->toHaveKey('alerts_token_hash');
});

test('otra cuenta no puede generar ni quitar avisos de un jugador ajeno', function () {
    $intruder = User::factory()->create();
    ($this->ana->pushSubscriptions())->create([
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/x',
        'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/x'),
        'public_key' => 'k',
        'auth_token' => 'a',
    ]);

    $this->actingAs($intruder)->post(route('players.alerts.issue', $this->ana))->assertForbidden();
    $this->actingAs($intruder)->delete(route('players.alerts.devices.destroy', $this->ana))->assertForbidden();

    expect($this->ana->fresh()->alerts_token_hash)->toBeNull()
        ->and(PushSubscription::count())->toBe(1);
});

test('el enlace de avisos muestra la página de instalación con la paleta del organizador', function () {
    $token = ($this->issue)();

    $this->get(($this->alertsUrl)($token))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page) => $page
            ->component('alerts/show')
            ->where('player.name', 'Ana')
            ->where('organizer', 'Alejandro')
            ->where('urls.subscribe', ($this->alertsUrl)($token, 'player-alerts.subscribe'))
            ->has('pushPublicKey'));

    $this->get(($this->alertsUrl)($token, 'player-alerts.manifest'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('start_url', "/avisos/{$this->ana->id}/{$token}")
        ->assertJsonPath('id', '/app/invitado')
        ->assertJsonPath('icons.0.src', '/icons/signature-192.png')
        ->assertJsonPath('icons.2.src', '/icons/signature-maskable-512.png');
});

test('un enlace inventado o de un jugador inactivo no revela nada', function () {
    $token = ($this->issue)();

    $this->get(($this->alertsUrl)(str_repeat('a', 64)))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('app/start')->where('alertsLinkUsed', true));

    $this->ana->update(['is_active' => false]);

    $this->get(($this->alertsUrl)($token))
        ->assertInertia(fn (Assert $page) => $page->component('app/start'));
    $this->get(($this->alertsUrl)($token, 'player-alerts.manifest'))->assertNotFound();
});

test('activar avisos guarda el móvil, envía un aviso de prueba y gasta el enlace', function () {
    $token = ($this->issue)();

    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)())
        ->assertOk()
        ->assertJson(['subscribed' => true]);

    expect(PushSubscription::sole()->player_id)->toBe($this->ana->id)
        ->and($this->ana->fresh()->alerts_token_hash)->toBeNull();
    Queue::assertPushed(SendDevicePush::class, fn (SendDevicePush $job) => $job->subscriptionId === PushSubscription::sole()->id);

    // El mismo enlace en otro móvil ya no sirve.
    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)('https://fcm.googleapis.com/fcm/send/other'))
        ->assertNotFound();
    $this->get(($this->alertsUrl)($token))
        ->assertInertia(fn (Assert $page) => $page->component('app/start')->where('alertsLinkUsed', true));

    expect(PushSubscription::count())->toBe(1);
});

test('generar un enlace nuevo invalida el anterior', function () {
    $old = ($this->issue)();
    $new = ($this->issue)();

    $this->postJson(($this->alertsUrl)($old, 'player-alerts.subscribe'), ($this->subscription)())->assertNotFound();
    $this->postJson(($this->alertsUrl)($new, 'player-alerts.subscribe'), ($this->subscription)())->assertOk();
});

test('el enlace no admite endpoints de servicios push desconocidos', function () {
    $token = ($this->issue)();

    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)('https://evil.example.com/push'))
        ->assertUnprocessable();

    expect($this->ana->fresh()->alerts_token_hash)->not->toBeNull();
});

test('el organizador puede quitar los avisos de los móviles del jugador', function () {
    $token = ($this->issue)();
    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)())->assertOk();

    $this->actingAs($this->owner)
        ->delete(route('players.alerts.devices.destroy', $this->ana))
        ->assertRedirect();

    expect(PushSubscription::count())->toBe(0);
});

test('la app instalada lleva al móvil con avisos a su sesión más reciente', function () {
    $endpoint = 'https://fcm.googleapis.com/fcm/send/ana-phone';

    $this->postJson(route('app.resume'), ['endpoint' => $endpoint])
        ->assertOk()
        ->assertExactJson(['subscribed' => false, 'url' => null]);

    $token = ($this->issue)();
    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)($endpoint))->assertOk();

    $this->postJson(route('app.resume'), ['endpoint' => $endpoint])
        ->assertOk()
        ->assertJson(['subscribed' => true, 'name' => 'Ana', 'url' => null]);

    $meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
    ]);
    $meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);

    $this->postJson(route('app.resume'), ['endpoint' => $endpoint])
        ->assertOk()
        ->assertJson(['subscribed' => true])
        ->assertJsonPath('url', fn ($url) => is_string($url) && $url !== '');
});

test('al unirse, la cuenta invitada puede activar avisos en su móvil', function () {
    $email = 'ana@example.test';
    $token = app(PlayerAccountLinkService::class)->invite($this->owner, $this->ana, $email, true);
    $ana = User::factory()->create(['email' => $email]);

    $this->actingAs($ana)
        ->get(route('players.account.join', $token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('push.url', route('players.account.push', $token))
            ->has('push.public_key'));

    $this->actingAs($ana)
        ->postJson(route('players.account.push', $token), ($this->subscription)())
        ->assertOk();

    expect(PushSubscription::sole()->player_id)->toBe($this->ana->id);
    Queue::assertPushed(SendDevicePush::class, fn (SendDevicePush $job) => $job->subscriptionId === PushSubscription::sole()->id);
});

test('una cuenta con otro correo no puede activar avisos desde una invitación ajena', function () {
    $token = app(PlayerAccountLinkService::class)->invite($this->owner, $this->ana, 'ana@example.test', true);
    $other = User::factory()->create(['email' => 'otro@example.test']);

    $this->actingAs($other)
        ->get(route('players.account.join', $token))
        ->assertInertia(fn (Assert $page) => $page->where('push', null));

    $this->actingAs($other)
        ->postJson(route('players.account.push', $token), ($this->subscription)())
        ->assertForbidden();

    expect(PushSubscription::count())->toBe(0);
});

test('sin claves push el panel avisa y no se puede activar nada', function () {
    config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);
    $token = PlayerAlertsLink::issue($this->ana);

    $this->actingAs($this->owner)
        ->get(route('players.show', $this->ana))
        ->assertInertia(fn (Assert $page) => $page->where('alerts.enabled', false));

    auth()->logout();
    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)())->assertNotFound();
});

test('la ficha resume por dónde le llegan los avisos al jugador', function () {
    $email = fn () => $this->actingAs($this->owner)->get(route('players.show', $this->ana));

    $email()->assertInertia(fn (Assert $page) => $page->where('alerts.email', 'none')->where('alerts.devices', 0));

    $this->ana->update(['contact_email' => 'ana@example.com']);
    $email()->assertInertia(fn (Assert $page) => $page->where('alerts.email', 'active'));

    config(['mail.default' => 'log']);
    $email()->assertInertia(fn (Assert $page) => $page->where('alerts.email', 'disabled'));

    $this->ana->forceFill(['email_unsubscribed_at' => now()])->save();
    $email()->assertInertia(fn (Assert $page) => $page->where('alerts.email', 'unsubscribed'));
});

test('los enlaces de avisos y de unirse llevan la foto de cabecera al compartirlos', function () {
    $cover = 'property="og:image" content="'.e(asset('images/catalog-shelf-comic.webp')).'"';
    $token = ($this->issue)();

    $this->get(($this->alertsUrl)($token))
        ->assertOk()
        ->assertSee($cover, false)
        ->assertSee('Activa tus avisos de Clover', false);

    $join = app(PlayerAccountLinkService::class)->invite($this->owner, $this->ana, 'ana@example.test', true);

    $this->get(route('players.account.join', $join))
        ->assertOk()
        ->assertSee($cover, false)
        ->assertSee('Únete al grupo en Clover', false);

    // Abrir la vista previa no gasta el enlace de avisos.
    expect(PlayerAlertsLink::find($this->ana->id, $token))->not->toBeNull();
});

test('con la sesión de organizador iniciada, un enlace de avisos ya usado lleva al panel', function () {
    $token = ($this->issue)();

    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)())
        ->assertOk();

    $this->actingAs($this->owner)
        ->get(($this->alertsUrl)($token))
        ->assertRedirect(route('dashboard'));
});

test('la bienvenida llega solo al móvil recién activado, no a los que ya tenía', function () {
    $tablet = 'https://fcm.googleapis.com/fcm/send/tablet';
    PushSubscription::create([
        'player_id' => $this->ana->id,
        'endpoint' => $tablet,
        'endpoint_hash' => PushSubscription::hashEndpoint($tablet),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
    $token = ($this->issue)();

    $this->postJson(($this->alertsUrl)($token, 'player-alerts.subscribe'), ($this->subscription)())->assertOk();

    $new = PushSubscription::query()->where('endpoint_hash', PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/ana-phone'))->sole();
    Queue::assertPushed(SendDevicePush::class, 1);
    Queue::assertPushed(SendDevicePush::class, fn (SendDevicePush $job) => $job->subscriptionId === $new->id);
});
