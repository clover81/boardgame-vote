<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggService;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->ownedCollections = collect(['Actual', 'Nueva'])->map(
        fn ($name) => GameCollection::create([
            'created_by' => $this->user->id,
            'name' => $name,
        ])
    );
    $this->foreignCollection = GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección de Ana',
    ]);
    $this->game = Game::create([
        'name' => 'The White Castle',
        'bgg_id' => 371942,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->originalCollectionIds = [
        $this->ownedCollections[0]->id,
        $this->foreignCollection->id,
    ];
    $this->game->collections()->attach($this->originalCollectionIds);
});

test('adding collections preserves all memberships and can be repeated without duplicates', function () {
    $this->actingAs($this->user);

    $back = route('games.index', ['collection_id' => $this->ownedCollections[1]->id, 'sort' => 'name_desc'], false);
    foreach ([
        [[], 'Juego añadido a las colecciones seleccionadas.'],
        [['back' => $back], 'El juego ya estaba en las colecciones seleccionadas.'],
    ] as [$query, $message]) {
        $this->post(route('games.collections.attach', ['game' => $this->game, ...$query]), [
            'collection_ids' => [$this->ownedCollections[1]->id],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('games.show', ['game' => $this->game, ...$query]))
            ->assertSessionHas('success', $message);
    }

    expect($this->game->collections->modelKeys())->toEqualCanonicalizing([
        ...$this->originalCollectionIds,
        $this->ownedCollections[1]->id,
    ]);
    expect($this->game->fresh()->name)->toBe('The White Castle');
    $this->assertDatabaseCount('games', 1);
    $this->assertDatabaseCount('game_collection_game', 3);
});

test('invalid collection additions are rejected without changing any memberships', function ($selection) {
    $collectionIds = match ($selection) {
        'foreign' => [$this->ownedCollections[1]->id, $this->foreignCollection->id],
        'nonexistent' => [$this->foreignCollection->id + 1],
        'empty' => [],
        'duplicate' => [$this->ownedCollections[1]->id, $this->ownedCollections[1]->id],
        'non-integer' => ['invalid'],
    };

    $this->actingAs($this->user)
        ->post(route('games.collections.attach', $this->game), ['collection_ids' => $collectionIds])
        ->assertSessionHasErrors(match ($selection) {
            'duplicate', 'non-integer' => 'collection_ids.0',
            default => 'collection_ids',
        });

    expect($this->game->collections->modelKeys())->toEqualCanonicalizing($this->originalCollectionIds);
    $this->assertDatabaseCount('game_collection_game', 2);
})->with(['foreign', 'nonexistent', 'empty', 'duplicate', 'non-integer']);

test('guests cannot add games to collections', function () {
    $this->post(route('games.collections.attach', $this->game), [
        'collection_ids' => [$this->ownedCollections[1]->id],
    ])->assertRedirect(route('login'));

    $this->assertDatabaseCount('game_collection_game', 2);
});

test('updating memberships requires previous ownership of the game', function () {
    $privateGame = Game::create([
        'name' => 'Juego de otra cuenta',
        'min_players' => 1,
        'max_players' => 4,
    ]);

    $privateGame->collections()->attach($this->foreignCollection);

    $this->actingAs($this->user)
        ->put(route('games.collections.update', $privateGame), [
            'collection_ids' => [$this->ownedCollections[1]->id],
        ])
        ->assertForbidden();

    expect($privateGame->fresh()->collections->modelKeys())
        ->toBe([$this->foreignCollection->id]);
});

test('updating owned memberships preserves other users collections', function () {
    $this->actingAs($this->user)
        ->from(route('games.index'))
        ->put(route('games.collections.update', $this->game), [
            'collection_ids' => [$this->ownedCollections[1]->id],
        ])
        ->assertRedirect(route('games.index'))
        ->assertSessionHasNoErrors();

    expect($this->game->fresh()->collections->modelKeys())
        ->toEqualCanonicalizing([
            $this->ownedCollections[1]->id,
            $this->foreignCollection->id,
        ]);
});

test('a manually created game of another account cannot be added to your collections', function () {
    $privateGame = Game::create([
        'name' => 'Prototipo casero',
        'min_players' => 2,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $privateGame->collections()->attach($this->foreignCollection->id);

    $this->actingAs($this->user)
        ->post(route('games.collections.attach', $privateGame), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertNotFound();

    expect($privateGame->collections()->pluck('game_collections.id')->all())
        ->toBe([$this->foreignCollection->id]);
    $this->actingAs($this->user)->get(route('games.show', $privateGame))->assertForbidden();
});

test('a shared BGG game already imported by another account can be added', function () {
    $sharedGame = Game::create([
        'name' => 'Cascadia',
        'bgg_id' => 295947,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $sharedGame->collections()->attach($this->foreignCollection->id);

    $this->actingAs($this->user)
        ->post(route('games.collections.attach', $sharedGame), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertRedirect();

    expect($sharedGame->collections()->where('game_collections.id', $this->ownedCollections[0]->id)->exists())->toBeTrue();
});

test('inactive games cannot enter new collections even when replacing a selection', function ($route) {
    $this->game->update(['is_active' => false]);

    $this->actingAs($this->user)
        ->call($route === 'games.collections.attach' ? 'POST' : 'PUT', route($route, $this->game), [
            'collection_ids' => [$this->ownedCollections[1]->id],
        ])
        ->assertSessionHasErrors(['collection_ids' => Game::INACTIVE_COLLECTION_MESSAGE]);

    expect($this->game->collections->modelKeys())->toEqualCanonicalizing($this->originalCollectionIds);
})->with(['games.collections.attach', 'games.collections.update', 'games.update']);

test('inactive games can stay in a collection or leave another without affecting other owners', function ($route) {
    $this->game->collections()->attach($this->ownedCollections[1]->id);
    $this->game->update(['is_active' => false]);

    $this->actingAs($this->user);
    foreach ([1, 2] as $attempt) {
        $this->put(route($route, $this->game), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    expect($this->game->collections->modelKeys())->toEqualCanonicalizing($this->originalCollectionIds);
})->with(['games.collections.update', 'games.update']);

test('individual BGG imports cannot reuse or link inactive games', function ($manual) {
    if ($manual) {
        $this->game->collections()->detach($this->foreignCollection->id);
        $this->game->update(['bgg_id' => null]);
    }
    $this->game->update(['is_active' => false]);
    $before = $this->game->fresh()->load('collections')->toArray();

    $this->actingAs($this->user)->post(route('games.store'), [
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [3, 4],
        'collection_ids' => [$this->ownedCollections[1]->id],
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942/the-white-castle',
    ])->assertSessionHasErrors(['collection_ids' => Game::INACTIVE_COLLECTION_MESSAGE]);

    expect($this->game->fresh()->load('collections')->toArray())->toBe($before);
    $this->assertDatabaseCount('games', 1);
})->with([true, false]);

test('BGG previews explain why an inactive game cannot be added', function ($source) {
    $this->game->update(['is_active' => false, 'bgg_id' => $source === 'manual' ? null : 371942]);
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn([
        'bgg_id' => 371942,
        'name' => 'The White Castle',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942',
    ]);
    $this->actingAs($this->user);

    if ($source === 'url') {
        $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn([]);
        $this->getJson(route('games.import-bgg', ['url' => '371942']))
            ->assertUnprocessable()->assertJsonPath('errors.url.0', Game::INACTIVE_COLLECTION_MESSAGE);
    } else {
        $this->getJson(route('games.bgg.show', 371942))
            ->assertUnprocessable()->assertJsonPath('message', Game::INACTIVE_COLLECTION_MESSAGE);
    }
})->with(['url', 'search', 'manual']);
