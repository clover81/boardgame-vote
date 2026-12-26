<?php

use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

/*
 * Los avisos de una cuenta van ligados al móvil. Antes, cerrar sesión no los
 * desligaba: quien usara después ese móvil seguía recibiendo los de la
 * cuenta anterior. Ahora se desliga solo el móvil donde se cierra sesión, se
 * conservan los demás móviles y el permiso como invitado, y al volver a
 * entrar con la misma cuenta se pueden recuperar.
 */
beforeEach(function () {
    $this->withoutVite();
    $keys = VAPID::createVapidKeys();
    config([
        'mail.guest_notifications' => true,
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
        'services.webpush.subject' => 'https://example.com',
    ]);
    Notification::fake();
    Queue::fake();

    $this->ana = User::factory()->create();
    $this->bea = User::factory()->create();
    $this->phone = 'https://fcm.googleapis.com/fcm/send/phone';
    $this->tablet = 'https://fcm.googleapis.com/fcm/send/tablet';
    $this->browser = fn (string $endpoint) => [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'AuthSecret'],
        'contentEncoding' => 'aes128gcm',
    ];
    $this->device = fn (string $endpoint) => PushSubscription::query()
        ->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->first();
    $this->linkDevice = fn (string $endpoint, array $owner) => PushSubscription::create([
        ...$owner,
        'endpoint' => $endpoint,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
});

test('cerrar sesión desliga la cuenta de este móvil y conserva sus otros móviles', function () {
    $this->actingAs($this->ana)->postJson('/settings/push', ($this->browser)($this->phone))->assertOk();
    ($this->linkDevice)($this->tablet, ['user_id' => $this->ana->id]);

    $this->post('/logout')->assertRedirect();

    $this->assertGuest();
    expect(($this->device)($this->phone))->toBeNull()
        ->and(($this->device)($this->tablet)->user_id)->toBe($this->ana->id);
});

test('cerrar sesión conserva el permiso independiente como invitado', function () {
    $organizer = User::factory()->create();
    $guest = Player::create(['created_by' => $organizer->id, 'name' => 'Ana']);
    ($this->linkDevice)($this->phone, ['player_id' => $guest->id, 'user_id' => $this->ana->id]);

    $this->actingAs($this->ana)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => true]);
    $this->post('/logout');

    $device = ($this->device)($this->phone);
    expect($device->user_id)->toBeNull()
        ->and($device->player_id)->toBe($guest->id)
        // Cerrar sesión no es rechazar los avisos de la cuenta.
        ->and($device->account_declined_by)->toBeNull();
});

test('el navegador indica su móvil al salir aunque la sesión no lo haya visto', function () {
    ($this->linkDevice)($this->phone, ['user_id' => $this->ana->id]);
    ($this->linkDevice)($this->tablet, ['user_id' => $this->bea->id]);

    $this->actingAs($this->ana)->post('/logout', ['push_endpoint' => $this->phone]);
    expect(($this->device)($this->phone))->toBeNull();

    // La dirección de un móvil de otra cuenta no se toca.
    $this->actingAs($this->ana)->post('/logout', ['push_endpoint' => $this->tablet]);
    expect(($this->device)($this->tablet)->user_id)->toBe($this->bea->id);
});

test('al cambiar de cuenta, la nueva no hereda los avisos y la original los recupera al volver', function () {
    $self = Player::create(['created_by' => $this->ana->id, 'name' => 'Ana']);
    $this->ana->forceFill(['self_player_id' => $self->id])->save();
    // El móvil avisa a Ana como invitada (su propio jugador) y como cuenta.
    ($this->linkDevice)($this->phone, ['player_id' => $self->id, 'user_id' => $this->ana->id]);
    $this->actingAs($this->ana)->postJson('/settings/push/status', ['endpoint' => $this->phone]);
    $this->post('/logout');

    // Bea entra en el mismo móvil: no recibe nada de Ana y no se liga sola.
    $this->actingAs($this->bea)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => false]);
    expect(($this->device)($this->phone)->user_id)->toBeNull();

    // Bea los activa a mano y luego sale.
    $this->postJson('/settings/push', ($this->browser)($this->phone))->assertOk();
    expect(($this->device)($this->phone)->user_id)->toBe($this->bea->id);
    $this->post('/logout');
    expect(($this->device)($this->phone)->user_id)->toBeNull();

    // Ana vuelve: el móvil avisa a su propio jugador, así que se liga de nuevo.
    $this->actingAs($this->ana->fresh())->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => true]);
    expect(($this->device)($this->phone)->user_id)->toBe($this->ana->id);
});

test('comprobar no desliga ni a la propia cuenta ni a otros móviles', function () {
    ($this->linkDevice)($this->phone, ['user_id' => $this->ana->id]);
    ($this->linkDevice)($this->tablet, ['user_id' => $this->bea->id]);

    $this->actingAs($this->ana)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => true]);

    expect(($this->device)($this->phone)->user_id)->toBe($this->ana->id)
        ->and(($this->device)($this->tablet)->user_id)->toBe($this->bea->id);
});
