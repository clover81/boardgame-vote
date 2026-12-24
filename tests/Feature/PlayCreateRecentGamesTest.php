<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('registrar partida indica cuándo se jugó cada juego y cuántas veces, solo con partidas propias', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $user->id, 'name' => 'Mía']);
    $azul = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4]);
    $heat = Game::create(['name' => 'Heat', 'min_players' => 1, 'max_players' => 6]);
    $azul->collections()->attach($collection);
    $heat->collections()->attach($collection);

    foreach (['2026-11-02', '2026-12-20'] as $date) {
        Play::create(['created_by' => $user->id, 'game_id' => $azul->id, 'played_at' => $date]);
    }
    // Las partidas de otra cuenta no cuentan.
    Play::create(['created_by' => $other->id, 'game_id' => $heat->id, 'played_at' => '2026-12-23']);

    $this->actingAs($user)
        ->get(route('plays.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('plays/create-manual')
            ->where('games.0.name', 'Azul')
            ->where('games.0.last_played_on', '2026-12-20')
            ->where('games.0.plays_count', 2)
            ->where('games.1.name', 'Heat')
            ->where('games.1.last_played_on', null)
            ->where('games.1.plays_count', 0)
            ->etc());
});
