<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggService;
use App\Services\GameCollectionMembershipService;
use Illuminate\Support\Facades\DB;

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

test('active BGG sync rejects manual membership changes atomically', function ($status, $route) {
    $target = $route === 'games.collections.attach' ? 1 : 0;
    $this->ownedCollections[$target]->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => $status])->save();
    $before = DB::table('game_collection_game')->orderBy('id')->get()->toJson();
    $this->actingAs($this->user);
    $payload = ['collection_ids' => [$this->ownedCollections[1]->id]];
    $response = match ($route) {
        'games.collections.attach' => $this->post(route($route, $this->game), $payload),
        'games.collections.detach' => $this->delete(route($route, [$this->game, $this->ownedCollections[0]])),
        default => $this->put(route($route, $this->game), $payload),
    };

    $response->assertSessionHasErrors(['collection_ids' => GameCollectionMembershipService::BUSY]);
    expect(DB::table('game_collection_game')->orderBy('id')->get()->toJson())->toBe($before);
})->with(['pending', 'running'])->with(['games.collections.attach', 'games.collections.detach', 'games.collections.update', 'games.update']);

test('unchanged syncing memberships and foreign rows keep their original ids and timestamps', function ($route) {
    $this->ownedCollections[0]->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => 'running'])->save();
    $snapshot = fn () => DB::table('game_collection_game')->whereIn('game_collection_id', $this->originalCollectionIds)
        ->orderBy('id')->get()->toJson();
    $before = $snapshot();
    $this->travel(1)->minute();
    $this->actingAs($this->user);

    foreach ([[0, 1], [0, 1], [0]] as $selection) {
        $this->put(route($route, $this->game), [
            'collection_ids' => $this->ownedCollections->only($selection)->pluck('id')->all(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        expect($snapshot())->toBe($before);
        $this->assertDatabaseCount('game_collection_game', count($selection) + 1);
    }
})->with(['games.collections.update', 'games.update']);

test('a sync starting after collection validation prevents the write', function () {
    $target = $this->ownedCollections[1];
    $started = false;
    DB::listen(function ($query) use ($target, &$started) {
        $sql = strtolower(str_replace(['`', '"'], '', $query->sql));
        if (! $started && str_starts_with($sql, 'select id from game_collections') && str_contains($sql, ' in (')) {
            $started = true;
            $target->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => 'pending'])->save();
        }
    });

    $this->actingAs($this->user)->post(route('games.collections.attach', $this->game), [
        'collection_ids' => [$target->id],
    ])->assertSessionHasErrors(['collection_ids' => GameCollectionMembershipService::BUSY]);

    expect($started)->toBeTrue();
    $this->assertDatabaseCount('game_collection_game', 2);
});

test('manual changes resume when a sync is no longer active', function ($status) {
    $target = $this->ownedCollections[1];
    $target->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => $status])->save();
    $this->actingAs($this->user)->post(route('games.collections.attach', $this->game), [
        'collection_ids' => [$target->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseCount('game_collection_game', 3);
})->with(['completed', 'failed', 'partial']);

test('a busy collection rolls back game creation and individual BGG imports', function ($source) {
    $target = $this->ownedCollections[1];
    $target->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => 'running'])->save();
    if ($source === 'manual') {
        $this->game->collections()->detach($this->foreignCollection);
        $this->game->update(['bgg_id' => null]);
    }
    $before = $this->game->fresh()->load('collections')->toArray();
    $this->actingAs($this->user)->post(route('games.store'), [
        'name' => $source === 'new' ? 'Heat' : 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [3, 4],
        'collection_ids' => [$target->id],
        'bgg_id' => $source === 'new' ? null : 371942,
    ])->assertSessionHasErrors(['collection_ids' => GameCollectionMembershipService::BUSY]);

    $this->assertDatabaseCount('games', 1);
    expect($this->game->fresh()->load('collections')->toArray())->toBe($before);
})->with(['new', 'manual', 'existing']);

test('global deletion cannot cascade into an expansion collection during sync', function ($kind) {
    $this->game->collections()->detach($this->foreignCollection);
    $target = $this->ownedCollections[1];
    $target->forceFill(['bgg_username' => 'player', 'bgg_sync_status' => 'pending'])->save();
    $expansion = $this->game->expansions()->create(['name' => 'Matcha']);
    $target->expansions()->attach($expansion);
    $this->actingAs($this->user);

    if ($kind === 'game') {
        $this->delete(route('games.destroy', $this->game))
            ->assertSessionHasErrors(['game' => GameCollectionMembershipService::BUSY]);
    } else {
        $this->delete(route('games.expansions.destroy', [$this->game, $expansion]))
            ->assertSessionHas('error', GameCollectionMembershipService::BUSY);
    }

    $this->assertDatabaseHas('game_collection_expansion', [
        'game_collection_id' => $target->id,
        'expansion_id' => $expansion->id,
    ]);
})->with(['game', 'expansion']);
