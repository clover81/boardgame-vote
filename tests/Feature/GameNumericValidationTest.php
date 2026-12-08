<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;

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
