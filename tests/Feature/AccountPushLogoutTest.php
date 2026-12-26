<?php

use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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

/*
 * Al cerrar sesión se leen los móviles y después se desligan. Si entretanto
 * otra petición los liga a otra cuenta o a un invitado, no debe deshacerse:
 * antes se guardaba (o se borraba) según lo leído.
 */
test('cerrar sesión no deshace lo que otra petición ligó entretanto', function (string $change) {
    $this->actingAs($this->ana)->postJson('/settings/push', ($this->browser)($this->phone))->assertOk();
    $guest = Player::create(['created_by' => $this->bea->id, 'name' => 'Invitada', 'is_active' => true]);

    // Justo después de leer el móvil, otra petición lo cambia.
    PushSubscription::retrieved(function (PushSubscription $read) use ($change, $guest) {
        PushSubscription::flushEventListeners();
        PushSubscription::query()->whereKey($read->id)->update(
            $change === 'otra cuenta' ? ['user_id' => $this->bea->id] : ['player_id' => $guest->id],
        );
    });

    $this->post('/logout')->assertRedirect();

    $device = ($this->device)($this->phone);
    expect($device)->not->toBeNull();
    if ($change === 'otra cuenta') {
        expect($device->user_id)->toBe($this->bea->id);
    } else {
        expect($device->user_id)->toBeNull()->and($device->player_id)->toBe($guest->id);
    }
})->with(['otra cuenta', 'un invitado']);

/*
 * La sesión anterior caducó sin cerrarla: el móvil sigue ligado a esa
 * cuenta. Cuando otra cuenta se identifica en ese navegador (que es el único
 * que conoce la dirección de avisos), la anterior deja de recibirlos aquí.
 * No se desactivan solo por caducar, y el permiso como invitado se conserva.
 */
test('otra cuenta en el mismo móvil tras caducar la sesión desliga la anterior', function () {
    $guest = Player::create(['created_by' => $this->bea->id, 'name' => 'Invitada', 'is_active' => true]);
    ($this->linkDevice)($this->phone, ['user_id' => $this->ana->id, 'player_id' => $guest->id]);
    ($this->linkDevice)($this->tablet, ['user_id' => $this->ana->id]);

    // Caducar no cambia nada por sí solo.
    expect(($this->device)($this->phone)->user_id)->toBe($this->ana->id);

    $this->actingAs($this->bea)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertOk()->assertJson(['subscribed' => false]);

    $phone = ($this->device)($this->phone);
    expect($phone->user_id)->toBeNull()
        ->and($phone->player_id)->toBe($guest->id)
        ->and($phone->account_declined_by)->toBeNull()
        // Los demás móviles de la cuenta anterior siguen igual.
        ->and(($this->device)($this->tablet)->user_id)->toBe($this->ana->id);

    // Sin permiso de invitado, el móvil se queda sin nadie y se borra.
    ($this->linkDevice)('https://fcm.googleapis.com/fcm/send/solo-ana', ['user_id' => $this->ana->id]);
    $this->postJson('/settings/push/status', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/solo-ana'])
        ->assertJson(['subscribed' => false]);
    expect(($this->device)('https://fcm.googleapis.com/fcm/send/solo-ana'))->toBeNull();
});

test('desactivarlos en la cuenta recuerda la decisión aunque el móvil siga como invitado', function () {
    $guest = Player::create(['created_by' => $this->ana->id, 'name' => 'Yo', 'is_active' => true]);
    ($this->linkDevice)($this->phone, ['user_id' => $this->ana->id, 'player_id' => $guest->id]);

    $this->actingAs($this->ana)->deleteJson('/settings/push', ['endpoint' => $this->phone])
        ->assertJson(['still_used' => true]);

    $phone = ($this->device)($this->phone);
    expect($phone->user_id)->toBeNull()
        ->and($phone->player_id)->toBe($guest->id)
        ->and($phone->account_declined_by)->toBe($this->ana->id);
});

/*
 * status liga solo el móvil del jugador de la cuenta, y solo si la cuenta no
 * lo desactivó. Esas condiciones se vuelven a exigir al guardar: si cambian
 * justo después de leer el móvil, no se liga.
 */
test('la vinculación automática comprueba sus condiciones al guardar', function (string $change) {
    $own = Player::create(['created_by' => $this->ana->id, 'name' => 'Yo', 'is_active' => true]);
    $other = Player::create(['created_by' => $this->bea->id, 'name' => 'Otra', 'is_active' => true]);
    $this->ana->forceFill(['self_player_id' => $own->id])->save();
    ($this->linkDevice)($this->phone, ['player_id' => $own->id]);

    // Sin cambios, se liga sola.
    $this->actingAs($this->ana)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => true]);
    DB::table('push_subscriptions')->update(['user_id' => null]);

    $done = false;
    DB::listen(function ($query) use (&$done, $change, $other) {
        if ($done || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, 'push_subscriptions')) {
            return;
        }
        $done = true;
        DB::table('push_subscriptions')->update(match ($change) {
            'la cuenta los desactiva' => ['account_declined_by' => $this->ana->id],
            'pasa a otro jugador' => ['player_id' => $other->id],
        });
    });

    $this->actingAs($this->ana)->postJson('/settings/push/status', ['endpoint' => $this->phone])
        ->assertJson(['subscribed' => false]);
    expect(($this->device)($this->phone)->user_id)->toBeNull();
})->with(['la cuenta los desactiva', 'pasa a otro jugador']);
