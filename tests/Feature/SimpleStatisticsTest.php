<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('estadisticas sencillas requieren autenticacion', function () {
    $this->get(route('statistics.index'))->assertRedirect(route('login'));
});

test('las estadisticas cuentan partidas propias y juegos de colecciones propias sin duplicados', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = fn (string $name, bool $active = true) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 4,
        'game_mode' => 'competitive', 'is_active' => $active,
    ]);
    $played = $game('Juego jugado');
    $withoutPlay = $game('Juego sin partidas');
    $uncollected = $game('Juego fuera de colección');
    $otherGame = $game('Juego ajeno');
    $inactive = $game('Juego inactivo', false);

    $first = GameCollection::create(['created_by' => $user->id, 'name' => 'Colección 1']);
    $second = GameCollection::create(['created_by' => $user->id, 'name' => 'Colección 2']);
    $foreign = GameCollection::create(['created_by' => $otherUser->id, 'name' => 'Ajena']);
    $first->games()->attach([$played->id, $withoutPlay->id, $inactive->id]);
    $second->games()->attach($played->id);
    $foreign->games()->attach([$played->id, $otherGame->id]);

    Play::create(['created_by' => $user->id, 'game_id' => $played->id, 'played_at' => '2026-11-01']);
    Play::create(['created_by' => $user->id, 'game_id' => $played->id, 'played_at' => '2026-11-03']);
    Play::create(['created_by' => $user->id, 'game_id' => $uncollected->id, 'played_at' => '2026-11-04']);
    Play::create(['created_by' => $otherUser->id, 'game_id' => $played->id, 'played_at' => '2026-11-05']);

    Play::create(['created_by' => $user->id, 'game_id' => $inactive->id, 'played_at' => '2026-11-06']);

    $response = $this->actingAs($user)->get(route('statistics.index'))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('statistics/index')
        ->where('summary', [
            'total_plays' => 4,
            'games_count' => 2,
            'games_with_plays' => 1,
            'games_without_plays' => 1,
        ])
        ->has('mostPlayed', 1)
        ->where('mostPlayed.0.id', $played->id)
        ->where('mostPlayed.0.times_played', 2)
        ->where('mostPlayed.0.last_played_at', '2026-11-03')
        ->where('unpickedGames', [])
    );
});

test('un usuario sin coleccion no ve datos de otros', function () {
    $this->withoutVite();
    $other = User::factory()->create();
    $game = Game::create([
        'name' => 'Ajeno', 'min_players' => 1, 'max_players' => 4,
        'game_mode' => 'competitive', 'is_active' => true,
    ]);
    $collection = GameCollection::create(['created_by' => $other->id, 'name' => 'Ajena']);
    $collection->games()->attach($game->id);
    Play::create(['created_by' => $other->id, 'game_id' => $game->id, 'played_at' => '2026-11-01']);

    $this->actingAs(User::factory()->create())->get(route('statistics.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', [
            'total_plays' => 0,
            'games_count' => 0,
            'games_with_plays' => 0,
            'games_without_plays' => 0,
        ])
        ->where('mostPlayed', [])
        ->where('unpickedGames', [])
        );
});

// Los marcadores antiguos siguen funcionando, sin mantener las estadísticas obsoletas.
test('rutas antiguas de estadisticas redirigen al resumen actual', function () {
    foreach (['/statistics/decisions', '/statistics/games'] as $oldUrl) {
        $this->get($oldUrl)->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->create());
    foreach (['/statistics/decisions', '/statistics/games'] as $oldUrl) {
        $this->get($oldUrl)->assertRedirect('/statistics');
    }
});

test('propone candidatos propios sin victoria ni partidas y cuenta sus votaciones resueltas', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $user->id, 'name' => 'Colección']);
    $games = collect(['Para repetir', 'Ganó alguna vez', 'Jugado', 'Aún empatado', 'Sin votos', 'Solo ajeno', 'Desempate ganador', 'Desempate perdedor', 'Abierta'])
        ->map(fn ($name) => Game::create(['name' => $name, 'min_players' => 2, 'max_players' => 4, 'game_mode' => 'competitive']));
    $collection->games()->attach($games->pluck('id')->all());

    $newPoll = function ($owner, string $token, array $choices, array $votes, array $attributes = []) {
        $poll = Poll::create($attributes + [
            'created_by' => $owner->id, 'token' => $token, 'name' => $token, 'status' => 'closed', 'single_choice' => true,
        ]);
        foreach ($choices as $index => $game) {
            $candidate = $poll->candidates()->create(['game_id' => $game->id]);
            for ($i = 0; $i < ($votes[$index] ?? 0); $i++) {
                $participant = $poll->participants()->create(['display_name' => "Jugador {$index}-{$i}"]);
                $participant->votes()->create([
                    'poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1,
                ]);
            }
        }

        return $poll;
    };

    $newPoll($user, 'PRIMERA', [$games[0], $games[1], $games[2]], [0, 2, 0]);
    $last = $newPoll($user, 'SEGUNDA', [$games[2], $games[0], $games[1]], [2, 0, 0]);
    $tie = $newPoll($user, 'EMPATE', [$games[1], $games[3]], [1, 1]);
    // Una ronda vinculada por error a otra cuenta no resuelve este empate.
    $newPoll($other, 'RONDA-AJENA', [$games[1], $games[3]], [2, 0], ['tie_break_for_poll_id' => $tie->id]);
    $newPoll($user, 'SIN-VOTOS', [$games[1], $games[4]], []);
    $newPoll($other, 'AJENA', [$games[5], $games[1]], [0, 1]);
    $newPoll($user, 'ABIERTA', [$games[1], $games[8]], [2, 0], ['status' => 'open']);

    $original = $newPoll($user, 'EMPATE-ORIGINAL', [$games[6], $games[7]], [1, 1]);
    $newPoll($user, 'SEGUNDA-RONDA', [$games[6], $games[7]], [1, 1], ['tie_break_for_poll_id' => $original->id]);
    $original->update(['tie_break_draw_winner_game_id' => $games[6]->id]);
    Play::create(['created_by' => $user->id, 'game_id' => $games[2]->id, 'played_at' => '2026-11-29']);

    $this->actingAs($user)->get(route('statistics.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('unpickedGames', 2)
            ->where('unpickedGames.0.id', $games[7]->id)
            ->where('unpickedGames.0.last_poll_id', $original->id)
            ->where('unpickedGames.0.poll_count', 1)
            ->where('unpickedGames.1.id', $games[0]->id)
            ->where('unpickedGames.1.last_poll_id', $last->id)
            ->where('unpickedGames.1.poll_count', 2)
            ->where('mostPlayed.0.id', $games[2]->id));
});

test('las consultas de desempate en estadisticas no crecen con cada votacion', function () {
    $this->withoutVite();

    $user = User::factory()->create();

    $collection = GameCollection::create([
        'created_by' => $user->id,
        'name' => 'Colección de rendimiento',
    ]);

    $games = collect(['Ganador', 'Pendiente'])->map(
        fn ($name) => Game::create([
            'name' => $name,
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
            'is_active' => true,
        ])
    );

    $collection->games()->attach($games->pluck('id')->all());

    $createTie = function (int $number) use ($user, $games) {
        $original = Poll::create([
            'created_by' => $user->id,
            'name' => "Original $number",
            'token' => "PERF-ORIGINAL-$number",
            'status' => 'closed',
            'single_choice' => true,
            'ranking_slots' => 1,
        ]);

        $round = Poll::create([
            'created_by' => $user->id,
            'name' => "Desempate $number",
            'token' => "PERF-ROUND-$number",
            'status' => 'closed',
            'single_choice' => true,
            'ranking_slots' => 1,
            'tie_break_for_poll_id' => $original->id,
        ]);

        foreach ([$original, $round] as $poll) {
            $candidates = $games->map(
                fn ($game) => $poll->candidates()->create([
                    'game_id' => $game->id,
                ])
            );

            $choices = $poll->id === $original->id
                ? [0, 1]
                : [0, 0];

            foreach ($choices as $index => $choice) {
                $participant = $poll->participants()->create([
                    'display_name' => "Jugador $index",
                ]);

                $participant->votes()->create([
                    'poll_id' => $poll->id,
                    'poll_candidate_id' => $candidates[$choice]->id,
                    'position' => 1,
                ]);
            }
        }
    };

    $measureQueries = function (int $expectedCount) use ($games) {
        $db = DB::connection();

        $db->flushQueryLog();
        $db->enableQueryLog();

        try {
            $this->get(route('statistics.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('unpickedGames', 1)
                    ->where('unpickedGames.0.id', $games[1]->id)
                    ->where('unpickedGames.0.poll_count', $expectedCount)
                );

            $queries = collect($db->getQueryLog());
            $voteQueries = $queries->filter(fn ($query) => preg_match('/\bfrom\s+[`"]?votes\b/i', $query['query'])
            );

            expect($voteQueries)->toHaveCount(1)
                ->and(strtolower($voteQueries->first()['query']))->toContain('group by');

            return $queries
                ->filter(fn ($query) => preg_match(
                    '/\bfrom\s+[`"]?(polls|poll_candidates|votes)\b/i',
                    $query['query']
                ))
                ->count();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
    };

    $this->actingAs($user);

    $createTie(1);

    $initialQueries = $measureQueries(1);

    foreach (range(2, 8) as $number) {
        $createTie($number);
    }

    $finalQueries = $measureQueries(8);

    expect($initialQueries)->toBeGreaterThan(0);
    expect($finalQueries)->toBe($initialQueries);
});
