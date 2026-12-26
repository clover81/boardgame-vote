<?php

use App\Http\Controllers\ExpansionController;
use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
    ]);
    $this->game = Game::create([
        'name' => 'The White Castle',
        'bgg_id' => 371942,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->game->collections()->attach($this->collection);
    $this->expansion = $this->game->expansions()->create([
        'bgg_id' => 123,
        'name' => 'Zeta',
        'image_url' => 'https://example.com/expansion.jpg',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/123',
        'youtube_url' => 'https://example.com/tutorial',
        'notes' => 'Mis notas',
        'is_active' => true,
    ]);
    $this->editUrl = route('games.edit', $this->game);
    $this->updateUrl = route('games.expansions.update', [$this->game, $this->expansion]);
    $this->deleteUrl = route('games.expansions.destroy', [$this->game, $this->expansion]);
    $this->payload = [
        'name' => 'Nombre editado',
        'image_url' => 'https://example.com/new.jpg',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/123/expansion',
        'youtube_url' => 'https://example.com/new-tutorial',
        'notes' => 'Notas editadas',
        'is_active' => false,
    ];
    $this->from($this->editUrl);
});

test('game editing receives all expansion fields sorted by name including inactive expansions', function () {
    $this->withoutVite();
    $alpha = $this->game->expansions()->create(['name' => 'Alfa', 'is_active' => false]);

    $this->actingAs($this->user)->get($this->editUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/edit')
            ->where('game.bgg_id', 371942)
            ->where('game.expansions', [
                [
                    'id' => $alpha->id,
                    'bgg_id' => null,
                    'name' => 'Alfa',
                    'image_url' => null,
                    'bgg_url' => null,
                    'youtube_url' => null,
                    'notes' => null,
                    'is_active' => false,
                ],
                $this->expansion->only(['id', 'bgg_id', 'name', 'image_url', 'bgg_url', 'youtube_url', 'notes', 'is_active']),
            ])
        );
});

test('an owner can patch expansion details without changing its parent or BGG ID', function () {
    $this->actingAs($this->user)->patch($this->updateUrl, [
        ...$this->payload,
        'bgg_id' => 999,
        'game_id' => 999,
    ])
        ->assertRedirect($this->editUrl)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Expansión actualizada.');

    $this->expansion->refresh();
    expect($this->expansion->only(array_keys($this->payload)))->toBe($this->payload)
        ->and($this->expansion->bgg_id)->toBe(123)
        ->and($this->expansion->game_id)->toBe($this->game->id);
});

test('invalid expansion updates leave the saved data unchanged', function ($field, $value) {
    $before = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)->patch($this->updateUrl, array_replace($this->payload, [$field => $value]))
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors($field);

    expect($this->expansion->fresh()->toArray())->toBe($before);
})->with([
    'missing name' => ['name', ''],
    'invalid image URL' => ['image_url', 'invalid'],
    'invalid active state' => ['is_active', 'invalid'],
]);

test('an expansion with plays cannot be deleted: it keeps its history and can be deactivated instead', function () {
    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Votación histórica',
        'token' => 'EXPANSIONHISTORY',
        'status' => 'closed',
    ]);
    $candidate = $poll->candidates()->create([
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
    ]);
    // Una partida sin puntos basta para bloquear el borrado.
    $play = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'poll_id' => $poll->id,
        'played_at' => '2026-10-28',
        'notes' => 'Historial conservado',
    ]);
    $player = Player::create(['name' => 'Ana', 'is_active' => true]);
    $play->players()->attach($player);
    $playBefore = $play->fresh()->toArray();
    $candidateBefore = $candidate->fresh()->toArray();
    $expansionBefore = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)->from($this->editUrl)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas('error', ExpansionController::HAS_PLAYS);

    expect($this->expansion->fresh()->toArray())->toBe($expansionBefore)
        ->and($play->fresh()->toArray())->toBe($playBefore)
        ->and($candidate->fresh()->toArray())->toBe($candidateBefore)
        ->and($play->fresh()->players->modelKeys())->toBe([$player->id]);

    // Desactivarla sí se puede, y la partida la conserva.
    $this->actingAs($this->user)->patch(route('games.expansions.update', [$this->game, $this->expansion]), [
        'name' => $this->expansion->name,
        'is_active' => false,
    ])->assertSessionHasNoErrors();

    expect($this->expansion->fresh()->is_active)->toBeFalse()
        ->and($play->fresh()->expansion_id)->toBe($this->expansion->id);
});

test('an expansion without plays is deleted and its own poll candidates keep the base game', function () {
    $poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Votación sin partidas',
        'token' => 'EXPANSIONNOPLAYS',
        'status' => 'closed',
    ]);
    $candidate = $poll->candidates()->create([
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
    ]);
    $participant = $poll->participants()->create(['display_name' => 'Ana']);
    $vote = $participant->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 1,
    ]);
    $otherExpansion = $this->game->expansions()->create(['name' => 'Otra expansión']);
    $otherPlay = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->game->id,
        'expansion_id' => $otherExpansion->id,
        'played_at' => '2026-10-28',
    ]);
    $candidateBefore = $candidate->fresh()->toArray();

    $this->actingAs($this->user)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Expansión eliminada.');

    $this->assertDatabaseMissing('expansions', ['id' => $this->expansion->id]);
    expect($candidate->fresh()->toArray())->toBe(array_replace($candidateBefore, ['expansion_id' => null]))
        ->and($otherPlay->fresh()->expansion_id)->toBe($otherExpansion->id);
    $this->assertDatabaseHas('votes', ['id' => $vote->id, 'poll_candidate_id' => $candidate->id]);
    $this->assertDatabaseHas('polls', ['id' => $poll->id]);
});

test('nested expansion actions reject an expansion belonging to a different game', function ($method) {
    $otherGame = Game::create([
        'name' => 'Heat',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
    ]);
    $otherExpansion = $otherGame->expansions()->create(['name' => 'Foreign expansion']);
    $before = Expansion::orderBy('id')->get()->toArray();
    $routeName = $method === 'patch' ? 'games.expansions.update' : 'games.expansions.destroy';

    $this->actingAs($this->user)->{$method}(route($routeName, [$this->game, $otherExpansion]), $this->payload)
        ->assertNotFound();

    expect(Expansion::orderBy('id')->get()->toArray())->toBe($before);
})->with(['patch', 'delete']);

test('expansion actions require ownership of the parent game', function ($method) {
    $this->game->collections()->detach();
    $before = $this->expansion->fresh()->toArray();
    $url = $method === 'patch' ? $this->updateUrl : $this->deleteUrl;

    $this->actingAs($this->user)->{$method}($url, $this->payload)->assertForbidden();

    expect($this->expansion->fresh()->toArray())->toBe($before);
})->with(['patch', 'delete']);

test('expansion actions require authentication', function ($method) {
    $url = $method === 'patch' ? $this->updateUrl : $this->deleteUrl;

    $this->{$method}($url, $this->payload)->assertRedirect(route('login'));

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
})->with(['patch', 'delete']);

test('an owner can add a manual expansion without overriding its parent or BGG identifier', function () {
    $data = [
        'name' => 'Matcha manual',
        'image_url' => 'https://example.com/manual.jpg',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/456',
        'youtube_url' => 'https://example.com/tutorial',
        'notes' => 'Nueva expansión',
        'game_id' => 999999,
        'bgg_id' => 456,
        'is_active' => false,
    ];

    $this->actingAs($this->user)
        ->post(route('expansions.store', $this->game), $data)
        ->assertRedirect($this->editUrl)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Expansión añadida.');

    $created = Expansion::query()
        ->where('game_id', $this->game->id)
        ->where('name', 'Matcha manual')
        ->firstOrFail();

    expect($created->bgg_id)->toBeNull()
        ->and($created->is_active)->toBeTrue()
        ->and($created->notes)->toBe('Nueva expansión')
        ->and($created->image_url)->toBe($data['image_url'])
        ->and($created->bgg_url)->toBe($data['bgg_url'])
        ->and($created->youtube_url)->toBe($data['youtube_url']);
});

test('manual expansion creation validates its fields and rejects duplicate names', function ($changes, $field) {
    $data = array_replace([
        'name' => 'Expansión nueva',
        'image_url' => 'https://example.com/cover.jpg',
    ], $changes);

    $before = Expansion::count();

    $this->actingAs($this->user)
        ->post(route('expansions.store', $this->game), $data)
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors($field);

    $this->assertDatabaseCount('expansions', $before);
})->with([
    'duplicate name' => [['name' => 'Zeta'], 'name'],
    'missing name' => [['name' => ''], 'name'],
    'invalid image URL' => [['image_url' => 'not-a-url'], 'image_url'],
    'URL exceeds column length' => [['image_url' => 'https://example.com/'.str_repeat('a', 240)], 'image_url'],
]);

test('a user cannot create an expansion for a game outside their collections', function () {
    $otherUser = User::factory()->create();
    $otherCollection = GameCollection::create([
        'created_by' => $otherUser->id,
        'name' => 'Colección ajena',
    ]);
    $this->game->collections()->detach();
    $this->game->collections()->attach($otherCollection);

    $this->actingAs($this->user)
        ->post(route('expansions.store', $this->game), ['name' => 'No permitida'])
        ->assertForbidden();

    $this->assertDatabaseCount('expansions', 1);
});

test('a guest cannot create a manual expansion', function () {
    $this->post(route('expansions.store', $this->game), ['name' => 'No permitida'])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('expansions', 1);
});

test('a shared game prevents global expansion deletion and preserves foreign history', function () {
    $otherUser = User::factory()->create();
    $otherCollection = GameCollection::create([
        'created_by' => $otherUser->id,
        'name' => 'Colección de otra persona',
    ]);
    $this->game->collections()->attach($otherCollection);
    $play = Play::create([
        'created_by' => $otherUser->id,
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'played_at' => '2026-11-01',
    ]);
    $poll = Poll::create([
        'created_by' => $otherUser->id,
        'name' => 'Votación ajena',
        'token' => 'SHAREDEXPANSION',
        'status' => 'closed',
    ]);
    $candidate = $poll->candidates()->create([
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
    ]);
    $participant = $poll->participants()->create(['display_name' => 'Ana']);
    $vote = $participant->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 1,
    ]);

    $this->actingAs($this->user)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas('error', 'No se ha eliminado la expansión: otra cuenta la utiliza en su colección.');

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
    $this->assertDatabaseHas('plays', ['id' => $play->id, 'expansion_id' => $this->expansion->id]);
    $this->assertDatabaseHas('poll_candidates', ['id' => $candidate->id, 'expansion_id' => $this->expansion->id]);
    $this->assertDatabaseHas('votes', ['id' => $vote->id, 'poll_candidate_id' => $candidate->id]);
    $this->assertDatabaseHas('game_collection_game', [
        'game_id' => $this->game->id,
        'game_collection_id' => $otherCollection->id,
    ]);
});

test('a BGG expansion linked to another users collection cannot be deleted globally', function () {
    $otherCollection = GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'BGG de otra persona',
    ]);
    $otherCollection->expansions()->attach($this->expansion);

    $this->actingAs($this->user)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas('error', 'No se ha eliminado la expansión: otra cuenta la utiliza en su colección.');

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
    $this->assertDatabaseHas('game_collection_expansion', [
        'game_collection_id' => $otherCollection->id,
        'expansion_id' => $this->expansion->id,
    ]);
});

test('expansion deletion rechecks access after locking the game and expansion', function () {
    Route::bind('game', fn () => $this->game);
    Route::bind('expansion', fn () => $this->expansion);

    $originalDispatcher = Expansion::getEventDispatcher();
    $dispatcher = clone $originalDispatcher;
    $dispatcher->listen('eloquent.retrieved: '.Expansion::class, function () {
        $this->collection->games()->detach($this->game->id);
    });
    Expansion::setEventDispatcher($dispatcher);

    try {
        $this->actingAs($this->user)->delete($this->deleteUrl)->assertForbidden();
    } finally {
        Expansion::setEventDispatcher($originalDispatcher);
    }

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
});

test('a historical play from another account prevents expansion deletion even if the game is no longer shared', function () {
    $otherUser = User::factory()->create();
    $play = Play::create([
        'created_by' => $otherUser->id,
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'played_at' => '2026-11-01',
    ]);

    $this->actingAs($this->user)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas('error', 'No se ha eliminado la expansión: figura en partidas o votaciones de otra cuenta.');

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
    $this->assertDatabaseHas('plays', ['id' => $play->id, 'expansion_id' => $this->expansion->id]);
});

test('a historical poll from another account prevents expansion deletion even if the game is no longer shared', function () {
    $otherUser = User::factory()->create();
    $poll = Poll::create([
        'created_by' => $otherUser->id,
        'name' => 'Votación ajena',
        'token' => 'HISTORICALPOLL',
        'status' => 'closed',
    ]);
    $candidate = $poll->candidates()->create([
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
    ]);

    $this->actingAs($this->user)->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas('error', 'No se ha eliminado la expansión: figura en partidas o votaciones de otra cuenta.');

    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
    $this->assertDatabaseHas('poll_candidates', ['id' => $candidate->id, 'expansion_id' => $this->expansion->id]);
});

test('a shared game prevents manual expansion creation', function () {
    $otherUser = User::factory()->create();

    $otherCollection = GameCollection::create([
        'created_by' => $otherUser->id,
        'name' => 'Colección del tester',
    ]);

    $this->game->collections()->attach($otherCollection);

    $before = Expansion::count();

    $this->actingAs($this->user)
        ->post(route('expansions.store', $this->game), [
            'name' => 'Expansión de prueba',
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('expansions', $before);
});

test('a shared game prevents global expansion editing', function () {
    $otherUser = User::factory()->create();

    $otherCollection = GameCollection::create([
        'created_by' => $otherUser->id,
        'name' => 'Colección del tester',
    ]);

    $this->game->collections()->attach($otherCollection);

    $before = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)
        ->patch($this->updateUrl, $this->payload)
        ->assertForbidden();

    expect($this->expansion->fresh()->toArray())->toBe($before);
});

test('an expansion linked to another users collection cannot be edited', function () {
    $otherUser = User::factory()->create();

    $otherCollection = GameCollection::create([
        'created_by' => $otherUser->id,
        'name' => 'Colección del tester',
    ]);

    $otherCollection->expansions()->attach($this->expansion);

    $before = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)
        ->patch($this->updateUrl, $this->payload)
        ->assertForbidden();

    expect($this->expansion->fresh()->toArray())->toBe($before);
});

test('foreign historical references prevent global expansion editing', function ($historyType) {
    $otherUser = User::factory()->create();

    if ($historyType === 'play') {
        Play::create([
            'created_by' => $otherUser->id,
            'game_id' => $this->game->id,
            'expansion_id' => $this->expansion->id,
            'played_at' => '2026-11-01',
        ]);
    } else {
        $poll = Poll::create([
            'created_by' => $otherUser->id,
            'name' => 'Votación histórica ajena',
            'token' => 'FOREIGNHISTORY',
            'status' => 'closed',
        ]);

        $poll->candidates()->create([
            'game_id' => $this->game->id,
            'expansion_id' => $this->expansion->id,
        ]);
    }

    $before = $this->expansion->fresh()->getAttributes();

    $this->actingAs($this->user)
        ->patch($this->updateUrl, $this->payload)
        ->assertForbidden();

    expect($this->expansion->fresh()->getAttributes())->toBe($before);
})->with([
    'partida de otra cuenta' => 'play',
    'votacion de otra cuenta' => 'poll',
]);

test('game references from other accounts protect all expansion mutations', function (string $reference) {
    $other = User::factory()->create();

    if ($reference === 'play') {
        Play::create([
            'created_by' => $other->id,
            'game_id' => $this->game->id,
            'played_at' => '2026-11-01',
        ]);
    } elseif ($reference === 'poll') {
        $poll = Poll::create([
            'created_by' => $other->id,
            'name' => 'Votación ajena',
            'token' => 'GAMEEXPANSIONPROTECTION',
            'status' => 'closed',
        ]);
        $poll->candidates()->create([
            'game_id' => $this->game->id,
        ]);
    } else {
        $collection = GameCollection::create([
            'created_by' => $other->id,
            'name' => 'Colección ajena de expansiones',
        ]);
        $anotherExpansion = $this->game->expansions()->create([
            'name' => 'Otra expansión',
            'is_active' => true,
        ]);
        $collection->expansions()->attach($anotherExpansion);
    }

    $before = $this->expansion->fresh()->getAttributes();
    $count = Expansion::count();

    $this->actingAs($this->user)
        ->post(route('expansions.store', $this->game), [
            'name' => 'No permitida',
        ])
        ->assertForbidden();

    $this->patch($this->updateUrl, $this->payload)
        ->assertForbidden();

    $this->delete($this->deleteUrl)
        ->assertRedirect($this->editUrl)
        ->assertSessionHas(
            'error',
            'No se ha eliminado la expansión: otra cuenta utiliza la ficha de este juego.'
        );

    expect($this->expansion->fresh()->getAttributes())->toBe($before);
    expect(Expansion::count())->toBe($count);
})->with(['play', 'poll', 'other_expansion']);

test('editing an expansion rejects duplicate names within the same game', function () {
    $this->game->expansions()->create([
        'name' => 'Nombre ocupado',
    ]);

    $before = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)
        ->patch($this->updateUrl, [
            ...$this->payload,
            'name' => 'Nombre ocupado',
        ])
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors('name');

    expect($this->expansion->fresh()->toArray())
        ->toBe($before);
});

test('editing an expansion allows keeping its current name', function () {
    $this->actingAs($this->user)
        ->patch($this->updateUrl, [
            ...$this->payload,
            'name' => $this->expansion->name,
        ])
        ->assertRedirect($this->editUrl)
        ->assertSessionHasNoErrors();

    expect($this->expansion->fresh()->name)
        ->toBe('Zeta');
});

test('expansions of different games may have the same name', function () {
    $otherGame = Game::create([
        'name' => 'Otro juego',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $otherGame->expansions()->create([
        'name' => 'Nombre compartido',
    ]);

    $this->actingAs($this->user)
        ->patch($this->updateUrl, [
            ...$this->payload,
            'name' => 'Nombre compartido',
        ])
        ->assertRedirect($this->editUrl)
        ->assertSessionHasNoErrors();

    expect($this->expansion->fresh()->name)
        ->toBe('Nombre compartido');
});

test('editing an expansion rejects URLs exceeding the database limit', function (string $field) {
    $before = $this->expansion->fresh()->toArray();

    $this->actingAs($this->user)
        ->patch($this->updateUrl, [
            ...$this->payload,
            $field => 'https://example.com/'.str_repeat('a', 240),
        ])
        ->assertRedirect($this->editUrl)
        ->assertSessionHasErrors($field);

    expect($this->expansion->fresh()->toArray())
        ->toBe($before);
})->with([
    'image_url',
    'bgg_url',
    'youtube_url',
]);

test('la ficha y la edición aplican los mismos permisos a las expansiones compartidas', function (bool $admin) {
    $this->withoutVite();
    config(['auth.catalog_admin_user_id' => $admin ? $this->user->id : null]);
    $other = GameCollection::create(['created_by' => User::factory()->create()->id, 'name' => 'Otra colección']);
    $this->actingAs($this->user);
    $show = route('games.show', $this->game);

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('sharedGame', false)
        ->where('globalFieldsReadOnly', false));

    $other->expansions()->attach($this->expansion);
    foreach ([$show, $this->editUrl] as $url) {
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('sharedGame', true)
            ->where('globalFieldsReadOnly', ! $admin)
            ->where('game.expansions.0.name', 'Zeta'));
    }
})->with([false, true]);

test('el alta manual revisa la pertenencia y el uso compartido al bloquear el juego', function (string $change) {
    $other = GameCollection::create(['created_by' => User::factory()->create()->id, 'name' => 'Otra colección']);
    Route::bind('game', fn () => $this->game);
    $original = Game::getEventDispatcher();
    $dispatcher = clone $original;
    $dispatcher->listen('eloquent.retrieved: '.Game::class, function (Game $game) use ($change, $other) {
        if ($change === 'retirado') {
            $this->collection->games()->detach($game->id);
        } else {
            $other->games()->syncWithoutDetaching([$game->id]);
        }
    });
    Game::setEventDispatcher($dispatcher);

    try {
        $this->actingAs($this->user)->post(route('expansions.store', $this->game), [
            'name' => 'Nueva expansión',
        ])->assertForbidden();
    } finally {
        Game::setEventDispatcher($original);
    }

    $this->assertDatabaseMissing('expansions', ['game_id' => $this->game->id, 'name' => 'Nueva expansión']);
})->with(['retirado', 'compartido']);
