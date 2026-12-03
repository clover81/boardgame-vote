<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
        'is_default' => true,
    ]);
    $this->game = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);
    $this->collection->games()->attach($this->game);
    $this->expansion = $this->game->expansions()->create(['name' => 'Matcha', 'is_active' => true]);
    $this->originalPlayer = Player::create([
        'created_by' => $this->user->id,
        'name' => 'Ana',
        'is_active' => true,
    ]);

    $this->newPlayer = Player::create([
        'created_by' => $this->user->id,
        'name' => 'Bea',
        'is_active' => true,
    ]);
    $this->poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Partida del domingo',
        'token' => 'UPDATETEST',
        'status' => 'closed',
    ]);
    $this->play = Play::create([
        'created_by' => $this->user->id,
        'poll_id' => $this->poll->id,
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'played_at' => '2026-10-25',
        'notes' => 'Notas originales',
    ]);
    $this->play->players()->attach($this->originalPlayer);
    $this->payload = [
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'played_at' => '2026-10-24',
        'notes' => 'Notas corregidas',
        'player_ids' => [$this->newPlayer->id],
    ];
    $this->assertPlayUnchanged = function () {
        $play = $this->play->fresh();
        expect($play->game_id)->toBe($this->game->id);
        expect($play->expansion_id)->toBe($this->expansion->id);
        expect($play->played_at->toDateString())->toBe('2026-10-25');
        expect($play->notes)->toBe('Notas originales');
        expect($play->players->modelKeys())->toBe([$this->originalPlayer->id]);
    };
});

test('update accepts a game from another owned collection and its active expansion', function () {
    $collection = GameCollection::create(['created_by' => $this->user->id, 'name' => 'Del grupo']);
    $foreignCollection = GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección ajena',
    ]);
    $game = Game::create([
        'name' => 'Heat',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
    ]);
    $game->collections()->attach([$collection->id, $foreignCollection->id]);
    $expansion = $game->expansions()->create(['name' => 'Expansión elegida', 'is_active' => true]);
    $this->payload['game_id'] = $game->id;
    $this->payload['expansion_id'] = $expansion->id;

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'))
        ->assertSessionHas('success', 'Partida actualizada correctamente.');

    $play = $this->play->fresh();
    expect($play->game_id)->toBe($game->id);
    expect($play->expansion_id)->toBe($expansion->id);
    expect($play->poll_id)->toBe($this->poll->id);
    expect($play->created_by)->toBe($this->user->id);
    expect($play->played_at->toDateString())->toBe('2026-10-24');
    expect($play->notes)->toBe('Notas corregidas');
    expect($play->players->modelKeys())->toBe([$this->newPlayer->id]);
});

test('editing a play can set and clear its winners', function () {
    $this->payload['winner_player_ids'] = [$this->newPlayer->id];

    $this->actingAs($this->user)
        ->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('play_player', [
        'play_id' => $this->play->id,
        'player_id' => $this->newPlayer->id,
        'is_winner' => 1,
    ]);

    $this->payload['winner_player_ids'] = [];

    $this->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('play_player', [
        'play_id' => $this->play->id,
        'player_id' => $this->newPlayer->id,
        'is_winner' => 0,
    ]);
});

test('editing rejects a winner who did not participate', function () {
    $this->payload['winner_player_ids'] = [$this->originalPlayer->id];

    $this->actingAs($this->user)
        ->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasErrors('winner_player_ids');

    expect($this->play->fresh()->players->modelKeys())
        ->toBe([$this->originalPlayer->id]);
});

test('editing without a winner field preserves existing winners', function () {
    $this->play->players()->updateExistingPivot(
        $this->originalPlayer->id,
        ['is_winner' => true]
    );
    $this->payload['player_ids'] = [$this->originalPlayer->id];

    $this->actingAs($this->user)
        ->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('play_player', [
        'play_id' => $this->play->id,
        'player_id' => $this->originalPlayer->id,
        'is_winner' => 1,
    ]);
});

test('update can clear an expansion', function ($input) {
    if ($input === 'omitted') {
        unset($this->payload['expansion_id']);
    } else {
        $this->payload['expansion_id'] = null;
    }

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'));

    expect($this->play->fresh()->expansion_id)->toBeNull();
})->with(['omitted', 'null']);

test('update rejects games outside owned collections without changing the play or players', function ($foreign) {
    $game = Game::create([
        'name' => 'Juego no disponible',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    if ($foreign) {
        $collection = GameCollection::create([
            'created_by' => User::factory()->create()->id,
            'name' => 'Colección ajena',
        ]);
        $collection->games()->attach($game);
    }
    $this->payload['game_id'] = $game->id;
    $this->payload['expansion_id'] = null;

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertNotFound();

    ($this->assertPlayUnchanged)();
})->with(['foreign' => true, 'uncollected' => false]);

test('update rejects expansions of another game and nonexistent expansions', function ($kind) {
    if ($kind === 'missing') {
        $this->payload['expansion_id'] = 999999;
    } else {
        $game = Game::create([
            'name' => 'Otro juego',
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
        ]);
        $expansion = $game->expansions()->create([
            'name' => 'Expansión no válida',
            'is_active' => true,
        ]);
        $this->payload['expansion_id'] = $expansion->id;
    }

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasErrors($kind === 'missing' ? 'expansion_id' : [
            'expansion_id' => 'La expansión seleccionada no pertenece a este juego.',
        ]);

    ($this->assertPlayUnchanged)();
})->with(['foreign', 'missing']);

test('update can retain an inactive owned game and its inactive expansion', function () {
    $this->game->update(['is_active' => false]);
    $this->expansion->update(['is_active' => false]);

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'));

    $play = $this->play->fresh();
    expect($play->game_id)->toBe($this->game->id);
    expect($play->expansion_id)->toBe($this->expansion->id);
    expect($play->notes)->toBe('Notas corregidas');
    expect($play->players->modelKeys())->toBe([$this->newPlayer->id]);
});

test('editing cannot change the original poll association through forged input', function ($hasPoll, $input) {
    if (! $hasPoll) {
        $this->play->update(['poll_id' => null]);
    }
    $expectedPollId = $this->play->poll_id;
    $this->payload['poll_id'] = match ($input) {
        'another poll' => Poll::create([
            'created_by' => $this->user->id,
            'name' => 'Otra votación',
            'token' => 'OTHERPOLL',
            'status' => 'closed',
        ])->id,
        'null' => null,
        'invalid' => 999999,
    };

    $this->actingAs($this->user)->put(route('plays.update', $this->play), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'));

    expect($this->play->fresh()->poll_id)->toBe($expectedPollId);
    expect($this->play->fresh()->notes)->toBe('Notas corregidas');
})->with([true, false])->with(['another poll', 'null', 'invalid']);

test('another user cannot update a play', function () {
    $this->actingAs(User::factory()->create())->put(route('plays.update', $this->play), $this->payload)
        ->assertForbidden();

    ($this->assertPlayUnchanged)();
});

test('updating a play requires authentication', function () {
    $this->put(route('plays.update', $this->play), $this->payload)
        ->assertRedirect(route('login'));

    ($this->assertPlayUnchanged)();
});

test('editing a linked play returns to its entry point', function (?string $back, array $pollQuery) {
    $fromPoll = $back !== null;
    $query = $fromPoll ? ['from' => 'poll', 'back' => $back] : [];
    $parameters = ['play' => $this->play, ...$query];
    $pollUrl = route('polls.show', ['poll' => $this->poll, ...$pollQuery]);

    $this->withoutVite();
    $this->actingAs($this->user)
        ->get(route('plays.edit', $parameters))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('plays/edit')
            ->where('pollReturn', $fromPoll ? ['url' => $pollUrl, 'back' => $back] : null)
        );

    $this->put(route('plays.update', $parameters), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect($fromPoll ? $pollUrl : route('plays.index'));

    expect($this->play->fresh()->notes)->toBe($this->payload['notes']);
})->with([
    'from the filtered polls list via the poll' => ['/polls?status=closed', ['back' => '/polls?status=closed']],
    'from the history via the poll' => ['/plays', ['from' => 'history']],
    'directly from the history' => [null, []],
]);

test('editing a registered play keeps the session origin for a linked poll', function (bool $linked) {
    $this->withoutVite();

    if ($linked) {
        $meetup = Meetup::create([
            'created_by' => $this->user->id,
            'name' => 'Noche de juegos',
            'starts_on' => now()->toDateString(),
        ]);
        $this->poll->update(['meetup_id' => $meetup->id, 'meetup_slot' => 1]);
    }

    $parameters = ['play' => $this->play, 'from' => 'meetup'];
    $pollUrl = route('polls.show', ['poll' => $this->poll, ...($linked ? ['from' => 'meetup'] : [])]);
    $this->actingAs($this->user)
        ->get(route('plays.edit', $parameters))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('pollReturn', [
            'url' => $pollUrl,
            'back' => null,
            ...($linked ? ['from' => 'meetup'] : []),
        ]));

    $this->put(route('plays.update', $parameters), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect($pollUrl);
})->with([true, false]);

test('editing a play returns only to its original game in the users collection', function (string $origin) {
    $this->withoutVite();
    $path = route('games.show', $this->game, false);
    $back = match ($origin) {
        'original' => $path.'?from=statistics',
        'unowned' => $path,
        'external' => 'https://example.com'.$path,
        'different' => '/games/'.($this->game->id + 1),
    };

    if ($origin === 'unowned') {
        $this->collection->games()->detach($this->game);
    }

    $this->actingAs($this->user)->get(route('plays.edit', ['play' => $this->play, 'back' => $back]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('gameReturn', $origin === 'original' ? $back : null));

    $this->put(route('plays.update', ['play' => $this->play, 'back' => $back]), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect($origin === 'original' ? $back : route('plays.index'));
})->with(['original', 'unowned', 'external', 'different']);
