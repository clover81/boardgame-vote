<?php

use App\Models\Player;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
});

test('phone numbers are normalized for whatsapp', function (string $input, ?string $expected) {
    expect(PhoneNumber::normalize($input))->toBe($expected);
})->with([
    'spanish mobile' => ['600 111 222', '+34600111222'],
    'with dashes' => ['600-11-12-22', '+34600111222'],
    'international' => ['+351 912 345 678', '+351912345678'],
    'double zero prefix' => ['0034 600111222', '+34600111222'],
    'empty' => ['', null],
    'letters' => ['llámame', null],
    'too short' => ['12345', null],
]);

test('the organizer can save a contact email and phone', function () {
    $this->actingAs($this->owner)->post(route('players.store'), [
        'name' => 'Ana',
        'contact_email' => ' Ana@Example.com ',
        'contact_phone' => '600 111 222',
    ])->assertSessionHasNoErrors();

    $player = Player::where('name', 'Ana')->firstOrFail();

    expect($player->contact_email)->toBe('ana@example.com')
        ->and($player->contact_phone)->toBe('+34600111222');
});

test('invalid contact details are rejected', function () {
    $this->actingAs($this->owner)->post(route('players.store'), [
        'name' => 'Ana',
        'contact_email' => 'no-es-un-correo',
        'contact_phone' => 'llámame',
    ])->assertSessionHasErrors(['contact_email', 'contact_phone']);
});

test('the edit form shows the contact and whether the player unsubscribed', function () {
    $player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Ana',
        'contact_email' => 'ana@example.com',
        'contact_phone' => '+34600111222',
        'email_unsubscribed_at' => now(),
    ]);

    $this->actingAs($this->owner)->get(route('players.edit', $player))
        ->assertInertia(fn (Assert $page) => $page
            ->where('player.contact_email', 'ana@example.com')
            ->where('player.contact_phone', '+34600111222')
            ->where('player.email_unsubscribed', true));
});

test('the edit form offers the email of the linked account', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Miki']);
    User::factory()->create(['email' => 'Miki@Example.com', 'profile_player_id' => $player->id]);

    $this->actingAs($this->owner)->get(route('players.edit', $player))
        ->assertInertia(fn (Assert $page) => $page
            ->where('player.contact_email', null)
            ->where('player.account_email', ['email' => 'miki@example.com', 'source' => 'account']));
});

test('without a linked account, the email of the pending invitation is offered', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Dani']);
    User::factory()->unverified()->create(['profile_player_id' => $player->id]);
    DB::table('player_account_invitations')->insert([
        'player_id' => $player->id,
        'email' => 'dani@example.com',
        'token_hash' => str_repeat('a', 64),
        'expires_at' => now()->addDays(7),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($this->owner)->get(route('players.edit', $player))
        ->assertInertia(fn (Assert $page) => $page
            ->where('player.account_email', ['email' => 'dani@example.com', 'source' => 'invitation']));
});

test('a player with no account or invitation offers no email', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Lucía']);

    $this->actingAs($this->owner)->get(route('players.edit', $player))
        ->assertInertia(fn (Assert $page) => $page->where('player.account_email', null));
});

test('a new email address receives notices again, the same one keeps the opt-out', function () {
    $player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Ana',
        'contact_email' => 'ana@example.com',
        'email_unsubscribed_at' => now(),
    ]);

    $this->actingAs($this->owner)->patch(route('players.update', $player), [
        'name' => 'Ana',
        'contact_email' => 'ana@example.com',
    ])->assertSessionHasNoErrors();
    expect($player->fresh()->email_unsubscribed_at)->not->toBeNull();

    $this->actingAs($this->owner)->patch(route('players.update', $player), [
        'name' => 'Ana',
        'contact_email' => 'ana.nueva@example.com',
    ])->assertSessionHasNoErrors();
    expect($player->fresh()->email_unsubscribed_at)->toBeNull();
});

test('updating without contact fields keeps the saved contact', function () {
    $player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Ana',
        'contact_email' => 'ana@example.com',
        'contact_phone' => '+34600111222',
    ]);

    $this->actingAs($this->owner)->patch(route('players.update', $player), ['name' => 'Ana María'])
        ->assertSessionHasNoErrors();

    expect($player->fresh()->only(['name', 'contact_email', 'contact_phone']))->toBe([
        'name' => 'Ana María',
        'contact_email' => 'ana@example.com',
        'contact_phone' => '+34600111222',
    ]);
});

test('contact details never leak when a player is serialized', function () {
    $player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Ana',
        'contact_email' => 'ana@example.com',
        'contact_phone' => '+34600111222',
    ]);

    expect($player->toArray())->not->toHaveKeys(['contact_email', 'contact_phone', 'email_unsubscribed_at']);
});

test('saving a player edited from its page returns to it with its origin', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $bea = Player::create(['created_by' => $this->owner->id, 'name' => 'Bea', 'is_active' => true]);
    $save = fn (?string $back) => $this->actingAs($this->owner)
        ->patch(route('players.update', ['player' => $ana, ...($back === null ? [] : ['back' => $back])]), ['name' => 'Ana'])
        ->assertSessionHasNoErrors();

    // Desde su ficha, abierta a su vez desde la de Bea («Suele jugar con»).
    $save("/players/{$ana->id}?back=%2Fplayers%2F{$bea->id}")
        ->assertRedirect("/players/{$ana->id}?back=%2Fplayers%2F{$bea->id}");
    // Con dos niveles: Jugadores → Carla → Bea → Ana; no se pierde Carla.
    $carla = Player::create(['created_by' => $this->owner->id, 'name' => 'Carla', 'is_active' => true]);
    $twoLevels = "/players/{$ana->id}?back=%2Fplayers%2F{$bea->id}%3Fback%3D%252Fplayers%252F{$carla->id}";
    $save($twoLevels)->assertRedirect($twoLevels);
    // Desde su ficha abierta en el listado.
    $save("/players/{$ana->id}")->assertRedirect(route('players.show', $ana));

    // Sin ficha de por medio, o con destinos que no son su ficha: al listado.
    foreach ([null, '/players', "/players/{$bea->id}", 'https://example.test', "/players/{$ana->id}?back=https://example.test", "/players/{$ana->id}?back=%2Fplayers%2F{$bea->id}%3Fback%3Dhttps%253A%252F%252Fexample.test"] as $back) {
        $save($back)->assertRedirect(route('players.index'));
    }
});
