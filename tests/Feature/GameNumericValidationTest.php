<?php

use App\Http\Controllers\GameController;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();

    $this->actingAs($this->user);

    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Colección de pruebas',
        'is_default' => true,
    ]);

    $this->game = Game::create([
        'name' => 'Juego original',
        'min_players' => 1,
        'max_players' => 4,
        'min_playtime' => 30,
        'max_playtime' => 60,
        'game_mode' => 'competitive',
    ]);

    $this->collection->games()->attach($this->game->id);

    $this->payload = [
        'name' => 'Juego modificado',
        'min_players' => 1,
        'max_players' => 4,
        'min_playtime' => 30,
        'max_playtime' => 60,
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [],
        'collection_ids' => [$this->collection->id],
    ];
});

test('crear un juego rechaza valores que exceden la capacidad de MySQL', function (
    array $attributes,
    string $field
) {
    $payload = array_replace($this->payload, $attributes);

    $this->post(route('games.store'), $payload)
        ->assertSessionHasErrors($field);

    $this->assertDatabaseMissing('games', [
        'name' => 'Juego modificado',
    ]);

    $this->assertDatabaseCount('games', 1);
})->with([
    'mínimo de jugadores superior a 255' => [
        ['min_players' => 256, 'max_players' => 256],
        'min_players',
    ],
    'máximo de jugadores superior a 255' => [
        ['max_players' => 256],
        'max_players',
    ],
    'duración mínima superior a 65535' => [
        ['min_playtime' => 65536, 'max_playtime' => 65536],
        'min_playtime',
    ],
    'duración máxima superior a 65535' => [
        ['max_playtime' => 65536],
        'max_playtime',
    ],
]);

test('editar un juego rechaza valores fuera de rango y conserva los datos', function (
    array $attributes,
    string $field
) {
    $payload = array_replace($this->payload, $attributes);

    $this->put(route('games.update', $this->game), $payload)
        ->assertSessionHasErrors($field);

    $this->assertDatabaseHas('games', [
        'id' => $this->game->id,
        'name' => 'Juego original',
        'min_players' => 1,
        'max_players' => 4,
        'min_playtime' => 30,
        'max_playtime' => 60,
    ]);

    expect(
        $this->collection->games()
            ->where('games.id', $this->game->id)
            ->exists()
    )->toBeTrue();
})->with([
    'mínimo de jugadores superior a 255' => [
        ['min_players' => 256, 'max_players' => 256],
        'min_players',
    ],
    'máximo de jugadores superior a 255' => [
        ['max_players' => 256],
        'max_players',
    ],
    'duración mínima superior a 65535' => [
        ['min_playtime' => 65536, 'max_playtime' => 65536],
        'min_playtime',
    ],
    'duración máxima superior a 65535' => [
        ['max_playtime' => 65536],
        'max_playtime',
    ],
]);

test('crear un juego admite los límites numéricos válidos', function () {
    $payload = array_replace($this->payload, [
        'min_players' => 255,
        'max_players' => 255,
        'min_playtime' => 65535,
        'max_playtime' => 65535,
    ]);

    $this->post(route('games.store'), $payload)
        ->assertRedirect()
        ->assertSessionDoesntHaveErrors();

    $this->assertDatabaseHas('games', [
        'name' => 'Juego modificado',
        'min_players' => 255,
        'max_players' => 255,
        'min_playtime' => 65535,
        'max_playtime' => 65535,
    ]);
});

test('editar un juego admite los límites numéricos válidos', function () {
    $payload = array_replace($this->payload, [
        'min_players' => 255,
        'max_players' => 255,
        'min_playtime' => 65535,
        'max_playtime' => 65535,
    ]);

    $this->put(route('games.update', $this->game), $payload)
        ->assertRedirect()
        ->assertSessionDoesntHaveErrors();

    $this->assertDatabaseHas('games', [
        'id' => $this->game->id,
        'min_players' => 255,
        'max_players' => 255,
        'min_playtime' => 65535,
        'max_playtime' => 65535,
    ]);
});

test('catalog hides inconsistent historic ideal counts without deleting them', function (int $maximum, int $invalid) {
    $this->game->update(['max_players' => $maximum]);
    $this->game->idealPlayerCounts()->createMany([
        ['player_count' => 3],
        ['player_count' => $invalid],
    ]);

    $this->get(route('games.index', ['players' => $invalid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('games/index')->has('games', 0));

    $this->get(route('games.index', ['players' => 3]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('games/index')
            ->has('games', 1)
            ->where('games.0.ideal_player_counts', [3]));

    $this->get(route('games.show', $this->game))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('games/show')
            ->where('game.ideal_player_counts', [3]));

    $this->assertDatabaseHas('game_ideal_player_counts', [
        'game_id' => $this->game->id,
        'player_count' => $invalid,
    ]);
})->with([
    'outside the supported range' => [4, 5],
    'above the ideal limit' => [25, 21],
]);

test('editing a stale game uses the submitted range for its new ideal counts', function () {
    $this->game->idealPlayerCounts()->create(['player_count' => 2]);

    // Simular un cambio entre la carga del modelo y la escritura.
    Game::query()->whereKey($this->game->id)->update(['max_players' => 2]);

    $request = Request::create('/games/'.$this->game->id, 'PUT', [
        ...$this->payload,
        'ideal_player_counts' => [4],
    ]);
    $request->setUserResolver(fn () => $this->user);

    app(GameController::class)->update($request, $this->game);

    $game = $this->game->fresh();
    expect($game->max_players)->toBe(4)
        ->and($game->idealPlayerCounts()->pluck('player_count')->all())->toBe([4]);
});

test('reducing the supported range replaces ideal counts with the submitted valid selection', function () {
    $this->game->idealPlayerCounts()->createMany([
        ['player_count' => 2],
        ['player_count' => 4],
    ]);

    $this->put(route('games.update', $this->game), [
        ...$this->payload,
        'max_players' => 3,
        'ideal_player_counts' => [2],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $game = $this->game->fresh();
    expect($game->max_players)->toBe(3)
        ->and($game->idealPlayerCounts()->pluck('player_count')->all())->toBe([2]);
});
