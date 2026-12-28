<?php

use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Str;

// El diálogo «Añadir jugador» del formulario de una sesión pide JSON con
// fetch: el jugador guardado llega en la respuesta de su propia petición.

/** @return array<string, string> */
function quickAddHeaders(User $user): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'X-Clover-Account' => (string) $user->id];
}

test('the quick add returns the saved player in its own response', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/players', ['name' => 'Ana', 'submission_key' => (string) Str::uuid()], quickAddHeaders($user))
        ->assertOk();

    $ana = Player::query()->where('created_by', $user->id)->sole();
    $response->assertExactJson(['player' => ['id' => $ana->id, 'name' => 'Ana', 'color' => 'violet']]);
    expect($ana->name)->toBe('Ana')
        // Nada queda en la sesión que comparten las pestañas.
        ->and(session('inertia.flash_data'))->toBeNull()
        ->and(session('success'))->toBeNull();
});

test('two meetup forms adding players interleaved each get their own player', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $keyA = (string) Str::uuid();
    $keyB = (string) Str::uuid();

    // A envía, B envía, B reintenta y A reintenta, con la misma sesión.
    $a = $this->postJson('/players', ['name' => 'Ana', 'submission_key' => $keyA], quickAddHeaders($user))->json('player.id');
    $b = $this->postJson('/players', ['name' => 'Ana', 'submission_key' => $keyB], quickAddHeaders($user))->json('player.id');
    $bAgain = $this->postJson('/players', ['name' => 'Ana', 'submission_key' => $keyB], quickAddHeaders($user))->json('player.id');
    $aAgain = $this->postJson('/players', ['name' => 'Ana', 'submission_key' => $keyA], quickAddHeaders($user))->json('player.id');

    $ids = Player::query()->where('created_by', $user->id)->orderBy('id')->pluck('id', 'submission_key');
    expect($ids)->toHaveCount(2)
        ->and($a)->toBe($ids[$keyA])->and($aAgain)->toBe($ids[$keyA])
        ->and($b)->toBe($ids[$keyB])->and($bAgain)->toBe($ids[$keyB]);
});

test('a retry returns the player of its own submission key, not the newest one', function () {
    $user = User::factory()->create();
    $payload = ['name' => 'Bea', 'submission_key' => (string) Str::uuid()];
    $this->actingAs($user);

    $first = $this->postJson('/players', $payload, quickAddHeaders($user))->json('player.id');
    // Otra pestaña añade a otra Bea mientras se pierde la respuesta.
    $other = $this->postJson('/players', ['name' => 'Bea', 'submission_key' => (string) Str::uuid()], quickAddHeaders($user))->json('player.id');

    // El reintento devuelve los datos guardados en el primer envío, aunque
    // este llegue distinto: la lista del formulario muestra el jugador real.
    $this->postJson('/players', [...$payload, 'name' => 'Beatriz', 'color' => 'teal'], quickAddHeaders($user))
        ->assertOk()
        ->assertExactJson(['player' => ['id' => $first, 'name' => 'Bea', 'color' => 'violet']]);

    expect($other)->not->toBe($first)
        ->and(Player::query()->where('created_by', $user->id)->count())->toBe(2);
});

test('the quick add does nothing when the account changed in another tab', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/players', ['name' => 'Ana', 'submission_key' => (string) Str::uuid()], quickAddHeaders($other))
        ->assertStatus(409)
        ->assertJson(['reason' => 'account_changed']);

    $this->assertDatabaseCount('players', 0);
});

test('the quick add reports validation errors as JSON', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/players', ['name' => ''], quickAddHeaders($user))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    $this->assertDatabaseCount('players', 0);
});

test('the quick add of another account never returns its player', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $key = (string) Str::uuid();
    $theirs = Player::create(['created_by' => $other->id, 'name' => 'Ana', 'color' => 'violet', 'is_active' => true, 'submission_key' => $key]);

    $mine = $this->actingAs($user)
        ->postJson('/players', ['name' => 'Ana', 'submission_key' => $key], quickAddHeaders($user))
        ->json('player.id');

    expect($mine)->not->toBe($theirs->id)
        ->and(Player::query()->find($mine)->created_by)->toBe($user->id);
});

test('the players form still returns to the players list', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/players?back=%2Fmeetups%2Fcreate', ['name' => 'Ana', 'submission_key' => (string) Str::uuid()])
        ->assertRedirect(route('players.index'))
        ->assertSessionHas('success', 'Jugador añadido correctamente.')
        ->assertSessionMissing('inertia.flash_data');
});
