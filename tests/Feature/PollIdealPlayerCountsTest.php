<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Poll;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->collection = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Colección de prueba',
    ]);
    $this->game = Game::create([
        'name' => 'Juego con ideales históricos',
        'min_players' => 2,
        'max_players' => 25,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);
    $this->collection->games()->attach($this->game->id);
    foreach ([1, 3, 21, 26] as $count) {
        $this->game->idealPlayerCounts()->create(['player_count' => $count]);
    }
    $this->poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Votación de prueba',
        'token' => 'IDEALPLAYERTEST',
        'status' => 'open',
    ]);
    $this->poll->candidates()->create(['game_id' => $this->game->id]);
    $this->participant = $this->poll->participants()->create([
        'display_name' => 'Ana',
        'vote_token' => str_repeat('a', 40),
    ]);
    $this->poll->participants()->create([
        'display_name' => 'Luis',
        'vote_token' => str_repeat('b', 40),
    ]);
});

test('la creacion de votaciones solo muestra ideales compatibles', function () {
    $this->actingAs($this->owner)->get(route('polls.create'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('polls/create')
        ->where('games.0.ideal_player_counts', [3]));
    expect($this->game->idealPlayerCounts()->count())->toBe(4);
});

test('la ficha privada de votacion solo muestra ideales compatibles', function () {
    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('polls/show')
        ->where('poll.candidates.0.game.ideal_player_counts', [3]));
    expect($this->game->idealPlayerCounts()->count())->toBe(4);
});

test('el enlace personal de voto solo muestra ideales compatibles', function () {
    $this->get(route('vote.participant.show', [$this->poll->token, $this->participant->vote_token]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('vote/show')
        ->where('poll.candidates.0.game.ideal_player_counts', [3]));
    expect($this->game->idealPlayerCounts()->count())->toBe(4);
});
