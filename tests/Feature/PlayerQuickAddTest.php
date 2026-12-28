<?php

use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Str;

test('a player added from a meetup form returns to that same form', function (string $back) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/players?back='.urlencode($back), ['name' => 'Ana', 'submission_key' => (string) Str::uuid()])
        ->assertSessionHasNoErrors()
        ->assertRedirect($back)
        ->assertSessionHas('success', 'Jugador añadido correctamente.');

    expect(Player::query()->where('created_by', $user->id)->pluck('name')->all())->toBe(['Ana']);
})->with(['/meetups/create', '/meetups/12/edit', '/meetups/7/duplicate']);

test('any other return address goes to the players list', function (string $back) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/players?back='.urlencode($back), ['name' => 'Ana'])
        ->assertRedirect(route('players.index'));
})->with([
    'otra web' => 'https://example.com/meetups/create',
    'sin barra' => '//example.com/meetups/create',
    'con consulta' => '/meetups/create?x=1',
    'otra pantalla' => '/polls/create',
    'id cero' => '/meetups/0/edit',
    'ruta añadida' => '/meetups/create/../../logout',
    'barra invertida' => '/meetups/create\\x',
]);

test('repeating the same submission from the meetup form does not duplicate the player', function () {
    $user = User::factory()->create();
    $payload = ['name' => 'Bea', 'submission_key' => (string) Str::uuid()];
    $this->actingAs($user);

    foreach (range(1, 2) as $attempt) {
        $this->post('/players?back=%2Fmeetups%2Fcreate', $payload)->assertRedirect('/meetups/create');
    }

    expect(Player::query()->where('created_by', $user->id)->count())->toBe(1);
});

test('validation errors keep the meetup form as the place to return', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/meetups/create')
        ->post('/players?back=%2Fmeetups%2Fcreate', ['name' => ''])
        ->assertRedirect('/meetups/create')
        ->assertSessionHasErrors('name');

    $this->assertDatabaseCount('players', 0);
});
