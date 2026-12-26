<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $collection = GameCollection::create(['created_by' => $this->user->id, 'name' => 'Juegos']);
    $this->cooperative = Game::create([
        'name' => 'Eternal Decks',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'cooperative',
        'game_modes' => ['cooperative', 'solo'],
    ]);
    $this->competitive = Game::create([
        'name' => 'Heat',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
    ]);
    $collection->games()->attach([$this->cooperative->id, $this->competitive->id]);
    $this->player = Player::create(['created_by' => $this->user->id, 'name' => 'Ana', 'is_active' => true]);
    $this->details = [
        'player_ids' => [$this->player->id],
        'played_at' => '2026-11-29',
        'notes' => 'Llegamos a la última ronda.',
    ];
    $this->poll = Poll::create([
        'created_by' => $this->user->id,
        'name' => 'Partida del domingo',
        'token' => 'COOP-RESULT',
        'status' => 'closed',
    ]);
    $this->poll->candidates()->create(['game_id' => $this->cooperative->id]);
});

test('a poll registers the cooperative team result and a competitive winner independently', function () {
    $this->get(route('plays.create-from-poll', $this->poll))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('games.0.uses_team_result', true)
            ->where('games.1.uses_team_result', false));

    $this->post(route('plays.store'), $this->details + [
        'poll_id' => $this->poll->id,
        'game_ids' => [$this->cooperative->id, $this->competitive->id],
        'team_results' => [$this->cooperative->id => 'won'],
        'winner_player_ids' => [$this->competitive->id => [$this->player->id]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('polls.show', $this->poll));

    $plays = Play::with('players')->get()->keyBy('game_id');
    $teamPlay = $plays[$this->cooperative->id];
    $individualPlay = $plays[$this->competitive->id];

    expect($teamPlay->team_result)->toBe('won')
        ->and($teamPlay->notes)->toBe($this->details['notes'])
        ->and((bool) $teamPlay->players->sole()->pivot->is_winner)->toBeFalse()
        ->and($individualPlay->team_result)->toBeNull()
        ->and((bool) $individualPlay->players->sole()->pivot->is_winner)->toBeTrue();

    $this->get(route('polls.show', $this->poll))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('poll.plays.0.team_result', 'won'));
    $this->get(route('games.show', $this->cooperative))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('history.plays.0.team_result', 'won'));
    $this->get(route('players.show', $this->player))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total_plays', 2)
            // La victoria individual y la de equipo se cuentan por separado.
            ->where('stats.wins', 1)
            ->where('stats.known_results', 1)
            ->where('stats.win_rate', 100)
            ->where('stats.team_wins', 1)
            ->where('stats.known_team_results', 1)
            ->where('recent_plays.0.id', $individualPlay->id)
            ->where('recent_plays.0.team_result', null)
            ->where('recent_plays.0.players.0.is_winner', true)
            ->where('recent_plays.1.id', $teamPlay->id)
            ->where('recent_plays.1.team_result', 'won')
            ->where('recent_plays.1.players.0.is_winner', false));
});

test('a cooperative defeat can be edited, left unspecified and seen in history', function () {
    $this->post(route('plays.store'), $this->details + [
        'game_ids' => [$this->cooperative->id],
        'team_results' => [$this->cooperative->id => 'lost'],
    ])->assertSessionHasNoErrors();

    $play = Play::sole();
    $this->get(route('plays.edit', $play))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('play.team_result', 'lost')
            ->where('play.notes', $this->details['notes']));
    $this->get(route('plays.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('plays.0.team_result', 'lost'));
    $this->get(route('players.show', $this->player))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recent_plays.0.team_result', 'lost'));

    $payload = $this->details + ['game_id' => $this->cooperative->id];
    $this->put(route('plays.update', $play), $payload)->assertSessionHasNoErrors();
    expect($play->fresh()->team_result)->toBe('lost');

    $this->put(route('plays.update', $play), $payload + ['team_result' => null])->assertSessionHasNoErrors();
    expect($play->fresh()->team_result)->toBeNull()
        ->and($play->fresh()->notes)->toBe($this->details['notes']);
});

test('team result validation rejects incompatible games and individual cooperative winners', function () {
    $this->post(route('plays.store'), $this->details + [
        'game_ids' => [$this->competitive->id],
        'team_results' => [$this->competitive->id => 'won'],
    ])->assertSessionHasErrors('team_results');

    $this->post(route('plays.store'), $this->details + [
        'game_ids' => [$this->cooperative->id],
        'team_results' => [$this->competitive->id => 'lost'],
    ])->assertSessionHasErrors('team_results');

    $this->post(route('plays.store'), $this->details + [
        'game_ids' => [$this->cooperative->id],
        'team_results' => [$this->cooperative->id => 'draw'],
    ])->assertSessionHasErrors('team_results.'.$this->cooperative->id);

    $this->post(route('plays.store'), $this->details + [
        'game_ids' => [$this->cooperative->id],
        'winner_player_ids' => [$this->cooperative->id => [$this->player->id]],
    ])->assertSessionHasErrors('winner_player_ids');

    expect(Play::count())->toBe(0);
});

test('editing cooperative legacy notes preserves recorded winners until they are removed', function () {
    $play = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->cooperative->id,
        'played_at' => $this->details['played_at'],
    ]);
    $play->players()->attach($this->player, ['is_winner' => true]);
    $payload = $this->details + ['game_id' => $this->cooperative->id];

    $this->put(route('plays.update', $play), $payload + ['team_result' => null])->assertSessionHasNoErrors();
    expect((bool) $play->players()->sole()->pivot->is_winner)->toBeTrue();

    // Las victorias guardadas la mantienen individual: no se mezclan con un
    // resultado del equipo sin quitarlas antes.
    $this->put(route('plays.update', $play), $payload + ['team_result' => 'won'])->assertSessionHasErrors('team_result');
    expect((bool) $play->players()->sole()->pivot->is_winner)->toBeTrue();

    $this->put(route('plays.update', $play), $payload + ['winner_player_ids' => []])->assertSessionHasNoErrors();
    $this->put(route('plays.update', $play), $payload + ['team_result' => 'won'])->assertSessionHasNoErrors();
    expect((bool) $play->players()->sole()->pivot->is_winner)->toBeFalse()
        ->and($play->fresh()->team_result)->toBe('won');
});

test('el resultado del equipo prevalece en todas las vistas y al quitarlo no reaparecen coronas', function (string $result) {
    $play = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->cooperative->id,
        'poll_id' => $this->poll->id,
        'played_at' => $this->details['played_at'],
        'team_result' => $result,
    ]);
    $play->players()->attach($this->player, ['is_winner' => true]);

    $this->get(route('plays.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.team_result', $result)
        ->where('plays.0.players.0.is_winner', false));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('recentPlays.0.team_result', $result)
        ->where('recentPlays.0.players.0.is_winner', false));
    $this->get(route('games.show', $this->cooperative))->assertInertia(fn (Assert $page) => $page
        ->where('history.plays.0.players.0.is_winner', false));
    $this->get(route('polls.show', $this->poll))->assertInertia(fn (Assert $page) => $page
        ->where('poll.plays.0.players.0.is_winner', false)
        ->where('poll.registered_play.players.0.is_winner', false));
    $this->get(route('plays.edit', $play))->assertInertia(fn (Assert $page) => $page
        ->where('play.team_result', $result)
        ->where('play.winner_player_ids', []));

    expect((bool) $play->players()->sole()->pivot->is_winner)->toBeTrue();
    $this->put(route('plays.update', $play), $this->details + [
        'game_id' => $this->cooperative->id,
        'team_result' => null,
    ])->assertSessionHasNoErrors();

    expect($play->fresh()->team_result)->toBeNull()
        ->and((bool) $play->players()->sole()->pivot->is_winner)->toBeFalse();
})->with(['won', 'lost']);

test('editar las notas mantiene los ganadores compartidos sin resultado de equipo', function () {
    $other = Player::create(['created_by' => $this->user->id, 'name' => 'Luis', 'is_active' => true]);
    $play = Play::create([
        'created_by' => $this->user->id,
        'game_id' => $this->competitive->id,
        'played_at' => $this->details['played_at'],
    ]);
    $ids = [$this->player->id, $other->id];
    $play->players()->attach($ids, ['is_winner' => true]);

    $this->put(route('plays.update', $play), [
        ...$this->details,
        'player_ids' => $ids,
        'game_id' => $this->competitive->id,
    ])->assertSessionHasNoErrors();

    $this->get(route('plays.edit', $play))->assertInertia(fn (Assert $page) => $page
        ->where('play.winner_player_ids', fn ($winners) => collect($winners)->sort()->values()->all() === $ids));
    $this->get(route('plays.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.players.0.is_winner', true)
        ->where('plays.0.players.1.is_winner', true));
});
