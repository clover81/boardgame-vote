<?php

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use App\Support\GameScoreStatistics;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Casa']);
    $this->azul = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 5, 'game_mode' => 'competitive', 'is_active' => true]);
    $this->pandemic = Game::create(['name' => 'Pandemic', 'min_players' => 1, 'max_players' => 5, 'game_mode' => 'cooperative', 'is_active' => true]);
    $collection->games()->attach([$this->azul->id, $this->pandemic->id]);
    $this->expansion = Expansion::create(['game_id' => $this->azul->id, 'name' => 'Pabellón', 'is_active' => true]);
    [$this->ana, $this->bea, $this->cris] = collect(['Ana', 'Bea', 'Cris'])
        ->map(fn ($name) => Player::create(['created_by' => $this->owner->id, 'name' => $name, 'is_active' => true]))
        ->all();
    $this->owner->forceFill(['self_player_id' => $this->ana->id])->save();

    // Partida con puntos por jugador (null = sin puntos) o del equipo.
    $this->play = function (Game $game, string $date, array $scores, array $extra = []) {
        $play = Play::create(['created_by' => $extra['created_by'] ?? $this->owner->id, 'game_id' => $game->id, 'played_at' => $date,
            'expansion_id' => $extra['expansion_id'] ?? null, 'team_result' => $extra['team_result'] ?? null, 'team_score' => $extra['team_score'] ?? null]);
        foreach ($scores as $playerId => $score) {
            $play->players()->attach($playerId, ['score' => $score, 'is_winner' => in_array($playerId, $extra['winners'] ?? [], true)]);
        }

        return $play;
    };
    $this->stats = fn (Game $game) => $this->actingAs($this->owner)->get(route('games.show', $game))
        ->viewData('page')['props']['score_stats'];
    $this->variant = fn (Game $game, string $key = 'base') => collect(($this->stats)($game)['variants'])->firstWhere('key', $key);
    $this->player = fn (array $variant, Player $player) => collect($variant['individual']['players'])->firstWhere('id', $player->id);
});

test('a game without scores shows no statistics', function () {
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => null, $this->bea->id => null], ['winners' => [$this->ana->id]]);

    expect(($this->stats)($this->azul))->toBeNull();
});

test('personal maximum, minimum and average handle zeros, negatives, decimals and plays without score', function () {
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 0, $this->bea->id => 10]);
    ($this->play)($this->azul, '2026-02-01', [$this->ana->id => -4.5, $this->bea->id => null]);
    ($this->play)($this->azul, '2026-03-01', [$this->ana->id => 12.25]);
    ($this->play)($this->azul, '2026-04-01', [$this->ana->id => null]);
    ($this->play)($this->azul, '2026-05-01', [$this->ana->id => 12.25]);

    $ana = ($this->player)(($this->variant)($this->azul), $this->ana);

    expect($ana['plays'])->toBe(5)
        ->and($ana['scored'])->toBe(4)
        // (0 - 4.5 + 12.25 + 12.25) / 4: el cero cuenta, la partida sin puntos no.
        ->and($ana['average'])->toBe(5)
        ->and($ana['max'])->toBe(['value' => 12.25, 'date' => '2026-03-01', 'times' => 2])
        ->and($ana['min'])->toBe(['value' => -4.5, 'date' => '2026-02-01', 'times' => 1])
        ->and(collect($ana['series'])->pluck('value')->all())->toBe([0, -4.5, 12.25, 12.25])
        ->and(collect($ana['series'])->pluck('date')->all())->toBe(['2026-01-01', '2026-02-01', '2026-03-01', '2026-05-01'])
        ->and(($this->stats)($this->azul)['self_player_id'])->toBe($this->ana->id);

    $bea = ($this->player)(($this->variant)($this->azul), $this->bea);
    expect([$bea['plays'], $bea['scored'], $bea['average']])->toBe([2, 1, 10]);
});

test('the base game and each expansion are never mixed', function () {
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 50]);
    ($this->play)($this->azul, '2026-01-02', [$this->ana->id => 90], ['expansion_id' => $this->expansion->id]);

    $variants = collect(($this->stats)($this->azul)['variants']);
    expect($variants->pluck('key')->all())->toBe(['base', 'expansion-'.$this->expansion->id])
        ->and($variants[1]['expansion'])->toBe(['id' => $this->expansion->id, 'name' => 'Pabellón'])
        ->and(($this->player)($variants[0], $this->ana)['max']['value'])->toBe(50)
        ->and(($this->player)($variants[1], $this->ana)['max']['value'])->toBe(90);
});

test('group records list every tied holder with the date each first reached it', function () {
    ($this->play)($this->azul, '2026-03-01', [$this->ana->id => 30, $this->bea->id => 5]);
    ($this->play)($this->azul, '2026-01-01', [$this->bea->id => 30, $this->cris->id => 5]);
    ($this->play)($this->azul, '2026-02-01', [$this->cris->id => 12]);

    $records = ($this->variant)($this->azul)['individual']['records'];
    expect($records['highest']['value'])->toBe(30)
        ->and(collect($records['highest']['holders'])->map(fn ($h) => [$h['name'], $h['date']])->all())
        ->toBe([['Bea', '2026-01-01'], ['Ana', '2026-03-01']])
        ->and($records['lowest']['value'])->toBe(5)
        ->and(collect($records['lowest']['holders'])->pluck('name')->all())->toBe(['Cris', 'Bea']);
});

test('a single player has no group records', function () {
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 3]);

    expect(($this->variant)($this->azul)['individual']['records'])->toBeNull();
});

test('team scores have their own statistics, apart from individual ones', function () {
    ($this->play)($this->pandemic, '2026-01-01', [$this->ana->id => null, $this->bea->id => null], ['team_result' => 'won', 'team_score' => 8]);
    ($this->play)($this->pandemic, '2026-02-01', [$this->ana->id => null], ['team_result' => 'lost', 'team_score' => 0]);
    ($this->play)($this->pandemic, '2026-03-01', [$this->ana->id => null], ['team_result' => 'lost']);

    $variant = ($this->variant)($this->pandemic);
    expect($variant['individual'])->toBeNull()
        ->and($variant['team'])->toMatchArray([
            'plays' => 3, 'scored' => 2, 'average' => 4,
            'max' => ['value' => 8, 'date' => '2026-01-01', 'times' => 1],
            'min' => ['value' => 0, 'date' => '2026-02-01', 'times' => 1],
        ]);
});

test('the kind of each play comes from what was recorded, not from the current classification', function () {
    // Individuales en un juego que pasa a cooperativo, y del equipo en uno
    // que pasa a competitivo: no cambian de bloque.
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 7, $this->bea->id => 2]);
    ($this->play)($this->azul, '2026-01-02', [$this->ana->id => null, $this->bea->id => null], ['winners' => [$this->bea->id]]);
    ($this->play)($this->pandemic, '2026-01-03', [$this->ana->id => null], ['team_score' => 15]);
    $this->azul->update(['game_mode' => 'cooperative']);
    $this->pandemic->update(['game_mode' => 'competitive']);

    $azul = ($this->variant)($this->azul);
    expect($azul['team'])->toBeNull()
        // La partida con ganadores y sin puntos cuenta como individual sin puntos.
        ->and(($this->player)($azul, $this->ana)['plays'])->toBe(2)
        ->and(($this->player)($azul, $this->ana)['scored'])->toBe(1);

    $pandemic = ($this->variant)($this->pandemic);
    expect($pandemic['individual'])->toBeNull()
        ->and($pandemic['team']['max']['value'])->toBe(15);
});

test('statistics cover the whole history, not just the visible page', function () {
    foreach (range(1, 25) as $day) {
        ($this->play)($this->azul, sprintf('2026-01-%02d', $day), [$this->ana->id => $day === 1 ? 999 : $day]);
    }

    $this->actingAs($this->owner)->get(route('games.show', ['game' => $this->azul, 'plays_page' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('history.plays', 10)
            ->where('score_stats.variants.0.individual.players.0.scored', 25)
            ->where('score_stats.variants.0.individual.players.0.max.value', 999)
            ->where('score_stats.variants.0.individual.players.0.max.date', '2026-01-01'));
});

test('the evolution keeps the latest plays in order and says when it is cut', function () {
    $limit = GameScoreStatistics::SERIES_LIMIT;
    foreach (range(1, $limit + 5) as $n) {
        ($this->play)($this->azul, now()->setDate(2025, 1, 1)->addDays($n)->toDateString(), [$this->ana->id => $n]);
    }

    $ana = ($this->player)(($this->variant)($this->azul), $this->ana);
    expect($ana['series'])->toHaveCount($limit)
        ->and($ana['series'][0]['value'])->toBe(6)
        ->and(end($ana['series'])['value'])->toBe($limit + 5)
        ->and($ana['series_truncated'])->toBeTrue()
        // Récords y media siguen sobre todo el historial.
        ->and($ana['min']['value'])->toBe(1)
        ->and($ana['scored'])->toBe($limit + 5);
});

test('editing or deleting a play updates the statistics', function () {
    $high = ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 40, $this->bea->id => 1]);
    ($this->play)($this->azul, '2026-02-01', [$this->ana->id => 10, $this->bea->id => 2]);

    DB::table('play_player')->where('play_id', $high->id)->where('player_id', $this->ana->id)->update(['score' => null]);
    $ana = ($this->player)(($this->variant)($this->azul), $this->ana);
    expect([$ana['scored'], $ana['max']['value'], $ana['average']])->toBe([1, 10, 10]);

    $this->actingAs($this->owner)->delete(route('plays.destroy', $high))->assertRedirect();
    $variant = ($this->variant)($this->azul);
    expect(($this->player)($variant, $this->ana)['plays'])->toBe(1)
        ->and(($this->player)($variant, $this->bea)['min']['value'])->toBe(2);
});

test('only the plays of the account are counted', function () {
    $other = User::factory()->create();
    $stranger = Player::create(['created_by' => $other->id, 'name' => 'Ajena', 'is_active' => true]);
    ($this->play)($this->azul, '2026-01-01', [$stranger->id => 500], ['created_by' => $other->id]);
    ($this->play)($this->azul, '2026-01-02', [$this->ana->id => 5]);

    $players = ($this->variant)($this->azul)['individual']['players'];
    expect(collect($players)->pluck('name')->all())->toBe(['Ana']);
});

test('the number of queries does not grow with players, plays or versions', function () {
    $count = function () {
        $game = $this->azul->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        GameScoreStatistics::for($game, $this->owner->id, $this->ana->id);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 1]);
    $few = $count();

    foreach (range(1, 8) as $n) {
        $player = Player::create(['created_by' => $this->owner->id, 'name' => 'J'.$n, 'is_active' => true]);
        ($this->play)($this->azul, '2026-02-0'.$n, [$player->id => $n, $this->bea->id => -$n], ['expansion_id' => $n % 2 ? $this->expansion->id : null]);
    }

    expect($few)->toBe(2)
        ->and($count())->toBe($few);
});

test('a change landing between the statistics queries cannot leave totals without their records', function () {
    ($this->play)($this->azul, '2026-01-01', [$this->ana->id => 5, $this->bea->id => 2]);
    ($this->play)($this->pandemic, '2026-01-02', [$this->ana->id => null], ['team_score' => 9]);

    // Justo después de la primera lectura de puntos, otra petición los
    // borra todos (como una edición o un borrado simultáneos).
    $done = false;
    DB::listen(function ($query) use (&$done) {
        if (! $done && str_contains($query->sql, 'play_player')) {
            $done = true;
            DB::table('play_player')->update(['score' => null]);
            DB::table('plays')->update(['team_score' => null]);
        }
    });

    $stats = GameScoreStatistics::for($this->azul->fresh(), $this->owner->id, $this->ana->id);

    // Lo leído es una sola foto coherente: totales, récords y evolución
    // de la misma lectura.
    $ana = collect($stats['variants'][0]['individual']['players'])->firstWhere('id', $this->ana->id);
    expect($done)->toBeTrue()
        ->and([$ana['scored'], $ana['max']['value'], $ana['min']['value'], $ana['average']])->toBe([1, 5, 5, 5])
        ->and(collect($ana['series'])->pluck('value')->all())->toBe([5]);
});
