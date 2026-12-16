<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->ownedCollections = collect(['Mi colección', 'Juegos del grupo', 'Nueva colección'])->map(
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
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->originalCollectionIds = [
        $this->ownedCollections[0]->id,
        $this->ownedCollections[1]->id,
        $this->foreignCollection->id,
    ];
    $this->game->collections()->attach($this->originalCollectionIds);
    $this->game->idealPlayerCounts()->create(['player_count' => 2]);

    $this->payload = [
        'name' => 'The White Castle actualizado',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [3, 4],
    ];
});

test('editing a game returns to its original listing', function (string $origin, string $destination, bool $shared) {
    if (! $shared) {
        $this->game->collections()->detach($this->foreignCollection);
    }

    $payload = $shared
        ? ['collection_ids' => [$this->ownedCollections[0]->id]]
        : [
            ...$this->payload,
            'collection_ids' => [$this->ownedCollections[0]->id],
        ];

    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'from' => $origin,
        ]), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route($destination));
})->with([
    'history with a shared game' => ['history', 'plays.index', true],
    'history with an exclusive game' => ['history', 'plays.index', false],
    'statistics with a shared game' => ['statistics', 'statistics.index', true],
    'statistics with an exclusive game' => ['statistics', 'statistics.index', false],
]);

test('an unrecognised origin cannot change the game update destination', function () {
    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'from' => 'https://example.com',
        ]), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));
});

test('editing from a poll preserves its origin and list filters', function (bool $shared) {
    if (! $shared) {
        $this->game->collections()->detach($this->foreignCollection);
    }

    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Votación de prueba',
        'token' => 'RETURNPOLL',
        'status' => 'closed',
    ]);
    $poll->candidates()->create(['game_id' => $this->game->id]);

    $list = '/polls?status=closed';
    $return = route('polls.show', [
        'poll' => $poll,
        'from' => 'history',
        'back' => $list,
    ], false);

    $payload = $shared
        ? ['collection_ids' => [$this->ownedCollections[0]->id]]
        : [
            ...$this->payload,
            'collection_ids' => [$this->ownedCollections[0]->id],
        ];

    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'poll_return' => $return,
        ]), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('polls.show', [
            'poll' => $poll,
            'from' => 'history',
            'back' => $list,
        ]));
})->with([
    'shared game' => [true],
    'exclusive game' => [false],
]);

test('editing a game preserves the session origin for a linked poll', function (bool $linked) {
    $meetup = $linked ? Meetup::create([
        'created_by' => $this->user->id,
        'name' => 'Noche de juegos',
        'starts_on' => now()->toDateString(),
    ]) : null;
    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Votación de prueba',
        'token' => 'MEETUPRETURN',
        'status' => 'closed',
        'meetup_id' => $meetup?->id,
        'meetup_slot' => $linked ? 1 : null,
    ]);
    $poll->candidates()->create(['game_id' => $this->game->id]);

    $origin = ['poll' => $poll, 'from' => 'meetup'];
    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'poll_return' => route('polls.show', $origin, false),
        ]), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('polls.show', $linked ? $origin : ['poll' => $poll]));
})->with([true, false]);

test('a registered game can return to its poll even if it was not a candidate', function () {
    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Partida registrada',
        'token' => 'RETURNPLAY',
        'status' => 'closed',
    ]);

    Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->game->id,
        'poll_id' => $poll->id,
        'played_at' => '2026-11-01',
    ]);

    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'poll_return' => route('polls.show', $poll, false),
        ]), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('polls.show', $poll));
});

test('editing a game rejects unrelated or external poll return destinations', function () {
    $foreign = Poll::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Votación ajena',
        'token' => 'FOREIGNRETURN',
        'status' => 'closed',
    ]);
    $foreign->candidates()->create(['game_id' => $this->game->id]);

    $unrelated = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Votación sin este juego',
        'token' => 'UNRELATEDRETURN',
        'status' => 'closed',
    ]);

    foreach ([
        'https://example.com',
        '//example.com',
        '/collections',
        '/polls/999999',
        route('polls.show', $foreign, false),
        route('polls.show', $unrelated, false),
    ] as $destination) {
        $this->actingAs($this->user)
            ->put(route('games.update', [
                'game' => $this->game,
                'poll_return' => $destination,
            ]), [
                'collection_ids' => [$this->ownedCollections[0]->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('games.index'));
    }
});

test('updating a shared game changes only the current users collection memberships', function () {
    $selectedIds = [
        $this->ownedCollections[0]->id,
        $this->ownedCollections[2]->id,
    ];

    $this->actingAs($this->user)->put(route('games.update', $this->game), [
        ...$this->payload,
        'collection_ids' => array_map('strval', $selectedIds),
    ])->assertSessionHasNoErrors()->assertRedirect(route('games.index'));

    $this->game->refresh();

    expect($this->game->name)->toBe('The White Castle');
    expect($this->game->collections->modelKeys())->toEqualCanonicalizing([
        ...$selectedIds,
        $this->foreignCollection->id,
    ]);
    expect($this->game->idealPlayerCounts->pluck('player_count')->all())
        ->toEqualCanonicalizing([2]);
});

test('invalid collections leave the game and all its memberships unchanged', function ($selection) {
    $collectionIds = match ($selection) {
        'foreign' => [$this->ownedCollections[0]->id, $this->foreignCollection->id],
        'nonexistent' => [$this->foreignCollection->id + 1],
        'duplicate' => [$this->ownedCollections[0]->id, $this->ownedCollections[0]->id],
        'non-integer' => ['invalid'],
        'not-array' => 'invalid',
    };
    $payload = $this->payload;
    $payload['collection_ids'] = $collectionIds;

    $returnUrl = route('games.edit', $this->game);
    $response = $this->actingAs($this->user)->from($returnUrl)->put(route('games.update', $this->game), $payload);

    $errorKey = match ($selection) {
        'duplicate', 'non-integer', 'nonexistent' => 'collection_ids.0',
        default => 'collection_ids',
    };
    $response->assertRedirect($returnUrl)
        ->assertSessionHasErrors($selection === 'foreign' ? [
            'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
        ] : $errorKey)
        ->assertSessionHasInput('collection_ids', $collectionIds);

    $this->game->refresh();

    expect($this->game->name)->toBe('The White Castle');
    expect($this->game->collections->modelKeys())->toEqualCanonicalizing($this->originalCollectionIds);
    expect($this->game->idealPlayerCounts->pluck('player_count')->all())->toBe([2]);
})->with(['foreign', 'nonexistent', 'duplicate', 'non-integer', 'not-array']);

test('removing all owned memberships preserves shared collections and related records', function ($input, $shared) {
    $this->withoutVite();
    if (! $shared) {
        $this->game->collections()->detach($this->foreignCollection);
    }
    $expansion = $this->game->expansions()->create(['name' => 'Matcha', 'is_active' => true]);
    $player = Player::create(['name' => 'Ana', 'is_active' => true]);
    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Partida del domingo',
        'token' => 'REMOVEMEMBERSHIP',
        'status' => 'closed',
    ]);
    $candidate = $poll->candidates()->create(['game_id' => $this->game->id]);
    $play = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->game->id,
        'expansion_id' => $expansion->id,
        'poll_id' => $poll->id,
        'played_at' => '2026-10-25',
    ]);
    $play->players()->attach($player);
    $playState = $play->fresh()->load('players')->toArray();
    $payload = $this->payload;
    if ($input !== 'omitted') {
        $payload['collection_ids'] = $input === 'null' ? null : [];
    }

    $this->actingAs($this->user)->put(route('games.update', $this->game), $payload)
        ->assertSessionHasNoErrors()->assertRedirect(route('games.index'));

    expect($this->game->fresh()->collections->modelKeys())
        ->toBe($shared ? [$this->foreignCollection->id] : []);
    expect($play->fresh()->load('players')->toArray())->toBe($playState);
    $this->assertDatabaseHas('games', ['id' => $this->game->id]);
    $this->assertDatabaseHas('expansions', ['id' => $expansion->id, 'game_id' => $this->game->id]);
    $this->assertDatabaseHas('polls', ['id' => $poll->id, 'status' => 'closed']);
    $this->assertDatabaseHas('poll_candidates', ['id' => $candidate->id, 'game_id' => $this->game->id]);

    $this->get(route('games.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('games', 0));
    $this->get(route('games.show', $this->game))->assertForbidden();
    $this->get(route('games.edit', $this->game))->assertForbidden();
    $this->put(route('games.update', $this->game), $payload)->assertForbidden();

    if ($shared) {
        $this->actingAs(User::findOrFail($this->foreignCollection->created_by))
            ->get(route('games.show', $this->game))->assertOk();
    }
})->with(['empty', 'null', 'omitted'])->with(['shared' => true, 'unshared' => false]);

test('editing a shared game receives only owned collections and memberships', function () {
    $this->withoutVite();
    $this->ownedCollections[2]->update(['is_default' => true]);

    $this->actingAs($this->user)->get(route('games.edit', $this->game))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/edit')
            ->has('collections', 3)
            ->where('collections.0.id', $this->ownedCollections[2]->id)
            ->where('collections.1.id', $this->ownedCollections[1]->id)
            ->where('collections.2.id', $this->ownedCollections[0]->id)
            ->where('game_collection_ids', fn ($ids) => collect($ids)->sort()->values()->all()
                === $this->ownedCollections->take(2)->pluck('id')->sort()->values()->all())
        );
});

test('editing a shared game marks global fields as read only', function () {
    $this->withoutVite();

    $this->actingAs($this->user)
        ->get(route('games.edit', $this->game))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/edit')
            ->where('globalFieldsReadOnly', true)
        );

    $this->game->collections()->detach($this->foreignCollection);

    $this->get(route('games.edit', $this->game))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('globalFieldsReadOnly', false)
        );
});

test('the configured catalogue administrator can edit shared records in their collection', function () {
    $this->withoutVite();
    config(['auth.catalog_admin_user_id' => (string) $this->user->id]);
    $expansion = $this->game->expansions()->create(['name' => 'Matcha']);
    $editUrl = route('games.edit', $this->game);
    $this->actingAs($this->user)->get($editUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('globalFieldsReadOnly', false)
            ->where('sharedGame', true)
        );

    $this->put(route('games.update', $this->game), [
        ...$this->payload,
        'collection_ids' => [$this->ownedCollections[0]->id],
    ])->assertSessionHasNoErrors();

    $this->from($editUrl)->patch(route('games.expansions.update', [$this->game, $expansion]), [
        'name' => 'Matcha actualizada',
    ])->assertRedirect($editUrl)->assertSessionHasNoErrors();

    $this->from($editUrl)->delete(route('games.expansions.destroy', [$this->game, $expansion]))
        ->assertRedirect($editUrl)
        ->assertSessionHas('error');

    expect($this->game->fresh()->name)->toBe($this->payload['name'])
        ->and($expansion->fresh()->name)->toBe('Matcha actualizada')
        ->and($this->game->collections()->pluck('game_collections.id')->all())
        ->toEqualCanonicalizing([$this->ownedCollections[0]->id, $this->foreignCollection->id]);

    $unowned = Game::create(['name' => 'Juego ajeno', 'min_players' => 1, 'max_players' => 4]);
    $this->foreignCollection->games()->attach($unowned);
    $this->get(route('games.edit', $unowned))->assertForbidden();
    $this->put(route('games.update', $unowned), $this->payload)->assertForbidden();
});

test('foreign expansion or history also protects the game editor', function ($reference) {
    $this->withoutVite();
    $this->game->collections()->detach($this->foreignCollection);

    $foreignId = (int) $this->foreignCollection->created_by;

    if ($reference === 'expansion') {
        $expansion = $this->game->expansions()->create([
            'name' => 'Expansión compartida',
            'is_active' => true,
        ]);
        $this->foreignCollection->expansions()->attach($expansion);
    } elseif ($reference === 'play') {
        Play::create([
            'created_by' => $foreignId,
            'game_id' => $this->game->id,
            'played_at' => '2026-11-01',
        ]);
    } else {
        $poll = Poll::create([
            'created_by' => $foreignId,
            'name' => 'Votación ajena',
            'token' => 'PROTECTEDGAMEEDITOR',
            'status' => 'closed',
        ]);
        $poll->candidates()->create(['game_id' => $this->game->id]);
    }

    $this->actingAs($this->user)
        ->get(route('games.edit', $this->game))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('globalFieldsReadOnly', true)
        );
})->with([
    'expansion',
    'play',
    'poll',
]);

test('games outside owned collections cannot be edited or updated', function ($hasForeignCollection) {
    $this->game->collections()->detach($this->ownedCollections->pluck('id'));
    if (! $hasForeignCollection) {
        $this->game->collections()->detach();
    }
    $before = $this->game->fresh()->load('collections', 'idealPlayerCounts')->toArray();

    $this->actingAs($this->user)->get(route('games.edit', $this->game))->assertForbidden();
    $this->put(route('games.update', $this->game), [
        ...$this->payload,
        'collection_ids' => [$this->ownedCollections[0]->id],
    ])->assertForbidden();
    $this->put(route('games.update', $this->game), [])->assertForbidden();

    expect($this->game->fresh()->load('collections', 'idealPlayerCounts')->toArray())->toBe($before);
})->with(['foreign collection' => true, 'uncollected' => false]);

test('editing and updating games requires authentication', function () {
    $this->get(route('games.edit', $this->game))->assertRedirect(route('login'));
    $this->put(route('games.update', $this->game), $this->payload)->assertRedirect(route('login'));
});

test('updating an unshared game can change its global fields', function () {
    $this->game->collections()->detach($this->foreignCollection);

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));

    expect($this->game->fresh()->name)->toBe($this->payload['name']);
    expect($this->game->fresh()->idealPlayerCounts->pluck('player_count')->all())
        ->toEqualCanonicalizing([3, 4]);
});

test('an expansion in another account protects the shared game during updates', function () {
    // La cuenta ajena conserva la expansión, pero no el juego base.
    $this->game->collections()->detach($this->foreignCollection);

    $expansion = $this->game->expansions()->create([
        'name' => 'Matcha',
        'is_active' => true,
    ]);

    $this->foreignCollection->expansions()->attach($expansion);

    $selectedIds = [
        $this->ownedCollections[0]->id,
        $this->ownedCollections[2]->id,
    ];

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'collection_ids' => $selectedIds,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));

    $game = $this->game->fresh();

    expect($game->name)->toBe('The White Castle');
    expect($game->collections->modelKeys())
        ->toEqualCanonicalizing($selectedIds);
    expect($game->idealPlayerCounts->pluck('player_count')->all())
        ->toBe([2]);

    $this->assertDatabaseHas('game_collection_expansion', [
        'game_collection_id' => $this->foreignCollection->id,
        'expansion_id' => $expansion->id,
    ]);
});

test('foreign historical records protect game details during updates', function ($history) {
    $this->game->collections()->detach($this->foreignCollection);

    $otherUserId = $this->foreignCollection->created_by;

    if ($history === 'play') {
        Play::create([
            'created_by' => $otherUserId,
            'game_id' => $this->game->id,
            'played_at' => '2026-11-01',
        ]);
    } else {
        $poll = Poll::create([
            'created_by' => $otherUserId,
            'name' => 'Votación histórica ajena',
            'token' => 'FOREIGNHISTORYGAME',
            'status' => 'closed',
        ]);

        $poll->candidates()->create([
            'game_id' => $this->game->id,
        ]);
    }

    $selectedIds = [
        $this->ownedCollections[0]->id,
        $this->ownedCollections[2]->id,
    ];

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'collection_ids' => $selectedIds,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'))
        ->assertSessionHas(
            'success',
            'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
        );

    $game = $this->game->fresh();

    expect($game->name)->toBe('The White Castle');
    expect($game->idealPlayerCounts->pluck('player_count')->all())
        ->toBe([2]);
    expect($game->collections->modelKeys())
        ->toEqualCanonicalizing($selectedIds);
})->with([
    'partida histórica de otra cuenta' => 'play',
    'votación histórica de otra cuenta' => 'poll',
]);

test('editing from a filtered game list returns to the same filters', function () {
    $this->game->collections()->detach($this->foreignCollection);

    $filters = [
        'collection_id' => $this->ownedCollections[0]->id,
        'q' => 'White Castle',
        'players' => 3,
        'sort' => 'name_desc',
    ];

    $back = route('games.index', $filters, false);

    $this->actingAs($this->user)
        ->put(route('games.update', [
            'game' => $this->game,
            'back' => $back,
        ]), [
            ...$this->payload,
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index', $filters));

    expect($this->game->fresh()->name)
        ->toBe('The White Castle actualizado');
});

test('rejects ideal player counts outside the supported player range', function () {
    $this->game->collections()->detach($this->foreignCollection);

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'max_players' => 4,
            'ideal_player_counts' => [3, 5],
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasErrors('ideal_player_counts.1');

    expect($this->game->fresh()->name)->toBe('The White Castle');
});

test('shared games accept collection-only changes without updating global data', function () {
    $selectedId = $this->ownedCollections[2]->id;

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            'collection_ids' => [$selectedId],
            'name' => '',
            'min_players' => 'invalido',
            'game_modes' => ['desconocido'],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));

    expect($this->game->fresh()->name)->toBe('The White Castle');

    expect($this->game->fresh()->collections->modelKeys())
        ->toEqualCanonicalizing([
            $selectedId,
            $this->foreignCollection->id,
        ]);

    expect($this->game->fresh()->idealPlayerCounts
        ->pluck('player_count')->all())->toBe([2]);
});

test('unshared games still require valid global fields', function () {
    $this->game->collections()->detach($this->foreignCollection);

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            'collection_ids' => [$this->ownedCollections[0]->id],
        ])
        ->assertSessionHasErrors([
            'name',
            'min_players',
            'max_players',
            'game_modes',
            'ideal_player_counts',
        ]);

    expect($this->game->fresh()->name)->toBe('The White Castle');
});

test('a shared game without ideal recommendations can update its collections', function () {
    $this->game->idealPlayerCounts()->delete();

    $selectedId = $this->ownedCollections[1]->id;

    $this->actingAs($this->user)
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'ideal_player_counts' => [],
            'collection_ids' => [$selectedId],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));

    expect($this->game->fresh()->collections->modelKeys())
        ->toEqualCanonicalizing([
            $selectedId,
            $this->foreignCollection->id,
        ])
        ->and($this->game->fresh()->idealPlayerCounts)->toHaveCount(0);
});

test('game updates recheck permissions and selected collections after validation', function (string $change) {
    if ($change !== 'shared access removed') {
        $this->game->collections()->detach($this->foreignCollection);
    }

    $selected = $this->ownedCollections[2];
    $changed = false;

    // Simular un cambio ocurrido después de comprobar las colecciones seleccionadas,
    // antes de adquirir el bloqueo de la ficha.
    DB::listen(function ($query) use ($change, $selected, &$changed) {
        $sql = strtolower(str_replace(['`', '"'], '', $query->sql));

        if (
            $changed
            || ! str_starts_with($sql, 'select id from game_collections')
            || ! str_contains($sql, 'created_by')
            || ! str_contains($sql, ' in (')
        ) {
            return;
        }

        $changed = true;

        if ($change === 'now shared') {
            $this->game->collections()->attach($this->foreignCollection);
        } elseif ($change === 'selected collection removed') {
            $selected->delete();
        } else {
            $this->game->collections()->detach($this->ownedCollections->pluck('id'));
        }
    });

    $response = $this->actingAs($this->user)
        ->from(route('games.edit', $this->game))
        ->put(route('games.update', $this->game), [
            ...$this->payload,
            'collection_ids' => [$selected->id],
        ]);

    expect($changed)->toBeTrue();

    if ($change === 'selected collection removed') {
        $response->assertRedirect(route('games.edit', $this->game))
            ->assertSessionHasErrors('collection_ids');
    } else {
        $response->assertForbidden();
    }

    expect($this->game->fresh()->name)->toBe('The White Castle')
        ->and($this->game->idealPlayerCounts()->pluck('player_count')->all())->toBe([2]);

    $this->assertDatabaseMissing('game_collection_game', [
        'game_id' => $this->game->id,
        'game_collection_id' => $selected->id,
    ]);
})->with([
    'now shared',
    'exclusive access removed',
    'shared access removed',
    'selected collection removed',
]);

test('una segunda pestaña no sobrescribe la ficha ni los ideales aunque coincida el segundo', function (string $change) {
    $this->withoutVite();
    $this->freezeTime();
    config(['auth.catalog_admin_user_id' => $this->user->id]);
    $url = route('games.update', $this->game);
    $edit = route('games.edit', $this->game);
    $opened = $this->actingAs($this->user)->get($edit);
    $ids = $opened->inertiaProps('game_collection_ids');
    $payload = [
        ...$this->payload,
        'edit_version' => $opened->inertiaProps('editVersion'),
        'original_collection_ids' => $ids,
        'collection_ids' => $ids,
    ];
    $this->from($edit)->put($url, $payload)->assertSessionHasNoErrors();

    $fresh = $this->get($edit)->inertiaProps('editVersion');
    if ($change === 'ideales') {
        $this->game->idealPlayerCounts()->delete();
        $this->game->idealPlayerCounts()->create(['player_count' => 2]);
    } else {
        $this->game->fresh()->update(['name' => 'Edición más reciente']);
    }

    $this->from($edit)->put($url, [
        ...$payload,
        'edit_version' => $fresh,
        'collection_ids' => [$this->ownedCollections[2]->id],
    ])->assertSessionHasErrors('edit_version');

    expect($this->game->fresh()->name)->toBe($change === 'ideales' ? $payload['name'] : 'Edición más reciente')
        ->and($this->game->idealPlayerCounts()->orderBy('player_count')->pluck('player_count')->all())
        ->toBe($change === 'ideales' ? [2] : [3, 4])
        ->and($this->game->collections()->allRelatedIds()->all())->toEqualCanonicalizing($this->originalCollectionIds);
})->with(['nombre', 'ideales']);

test('una selección antigua no deshace altas ni bajas personales', function (bool $added) {
    $this->withoutVite();
    $edit = route('games.edit', $this->game);
    $opened = $this->actingAs($this->user)->get($edit);
    $ids = $opened->inertiaProps('game_collection_ids');
    if ($added) {
        $this->game->collections()->attach($this->ownedCollections[2]);
    } else {
        $this->game->collections()->detach($this->ownedCollections[1]);
    }
    $current = $this->game->collections()->allRelatedIds()->all();

    $this->from($edit)->put(route('games.update', $this->game), [
        'edit_version' => $opened->inertiaProps('editVersion'),
        'original_collection_ids' => $ids,
        'collection_ids' => $ids,
    ])->assertSessionHasErrors('collection_ids');

    expect($this->game->collections()->allRelatedIds()->all())->toEqualCanonicalizing($current);
})->with([true, false]);

test('una edición del administrador no impide cambiar solo las colecciones propias', function () {
    $this->withoutVite();
    $opened = $this->actingAs($this->user)->get(route('games.edit', $this->game));
    $this->game->fresh()->update(['name' => 'Nombre corregido']);

    $this->put(route('games.update', $this->game), [
        ...$this->payload,
        'edit_version' => $opened->inertiaProps('editVersion'),
        'original_collection_ids' => array_reverse($opened->inertiaProps('game_collection_ids')),
        'collection_ids' => [$this->ownedCollections[2]->id],
    ])->assertSessionHasNoErrors();

    expect($this->game->fresh()->name)->toBe('Nombre corregido')
        ->and($this->game->collections()->allRelatedIds()->all())
        ->toEqualCanonicalizing([$this->foreignCollection->id, $this->ownedCollections[2]->id]);
});

test('una pestaña de solo lectura no escribe datos globales al dejar de compartir la ficha', function () {
    $this->withoutVite();
    $opened = $this->actingAs($this->user)->get(route('games.edit', $this->game));
    $this->game->collections()->detach($this->foreignCollection);

    $this->put(route('games.update', $this->game), [
        ...$this->payload,
        'edit_version' => $opened->inertiaProps('editVersion'),
        'original_collection_ids' => $opened->inertiaProps('game_collection_ids'),
        'collection_ids' => [],
    ])->assertSessionHasErrors('edit_version');

    expect($this->game->fresh()->name)->toBe('The White Castle')
        ->and($this->game->collections()->count())->toBe(2);
});
