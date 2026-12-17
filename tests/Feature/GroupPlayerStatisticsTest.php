<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->friend = User::factory()->create();
    $this->outsider = User::factory()->create();

    $this->miki = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->miguel = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miguel',
        'color' => 'red',
        'is_active' => true,
    ]);

    $this->friend->forceFill([
        'profile_player_id' => $this->miki->id,
        'group_statistics_player_id' => $this->miki->id,
    ])->save();

    $this->game = Game::create([
        'name' => 'Juego competitivo',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->cooperative = Game::create([
        'name' => 'Juego cooperativo',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'cooperative',
    ]);

    $this->recordPlay = function (
        array $participants,
        ?string $teamResult = null,
        ?User $owner = null
    ) {
        $play = Play::create([
            'created_by' => ($owner ?? $this->owner)->id,
            'game_id' => $teamResult === null
                ? $this->game->id
                : $this->cooperative->id,
            'played_at' => now()->toDateString(),
            'team_result' => $teamResult,
        ]);

        $play->players()->attach($participants);

        return $play;
    };

    $this->stats = fn () => app(GroupStatisticsService::class)
        ->forUser($this->friend->fresh());
});

test('las partidas sin ganador no cuentan como derrotas', function () {
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => true],
        $this->miguel->id => ['is_winner' => false],
    ]);

    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => false],
        $this->miguel->id => ['is_winner' => false],
    ]);

    $ranking = collect(($this->stats)()['ranking'])
        ->keyBy('id');

    $miki = $ranking->get($this->miki->id);
    $miguel = $ranking->get($this->miguel->id);

    expect($miki['total_plays'])->toBe(2)
        ->and($miki['wins'])->toBe(1)
        ->and($miki['known_results'])->toBe(1)
        ->and($miki['win_rate'])->toBe(100)
        ->and($miguel['wins'])->toBe(0)
        ->and($miguel['win_rate'])->toBe(0);
});

test('sin resultados registrados el porcentaje es desconocido', function () {
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => false],
    ]);

    $player = ($this->stats)()['ranking'][0];

    expect($player['total_plays'])->toBe(1)
        ->and($player['known_results'])->toBe(0)
        ->and($player['win_rate'])->toBeNull();
});

test('las partidas cooperativas se contabilizan por separado', function () {
    foreach (['won', 'lost'] as $result) {
        ($this->recordPlay)([
            $this->miki->id => ['is_winner' => false],
            $this->miguel->id => ['is_winner' => false],
        ], $result);
    }

    $ranking = collect(($this->stats)()['ranking'])
        ->keyBy('id');

    $miki = $ranking->get($this->miki->id);

    expect($miki['total_plays'])->toBe(2)
        ->and($miki['wins'])->toBe(0)
        ->and($miki['known_results'])->toBe(0)
        ->and($miki['win_rate'])->toBeNull()
        ->and($miki['team_wins'])->toBe(1)
        ->and($miki['known_team_results'])->toBe(2);
});

test('los compañeros solo cuentan partidas jugadas juntos', function () {
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => true],
        $this->miguel->id => ['is_winner' => false],
    ]);

    ($this->recordPlay)([
        $this->miguel->id => ['is_winner' => true],
    ]);

    $stats = ($this->stats)();

    expect($stats['companions'])->toHaveCount(1)
        ->and($stats['companions'][0]['name'])->toBe('Miguel')
        ->and($stats['companions'][0]['plays_together'])->toBe(1);
});

test('el ranking no incluye participantes ni partidas de otras cuentas', function () {
    $foreign = Player::create([
        'created_by' => $this->outsider->id,
        'name' => 'Jugador ajeno',
        'is_active' => true,
    ]);

    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => true],
        $foreign->id => ['is_winner' => false],
    ]);

    ($this->recordPlay)([
        $foreign->id => ['is_winner' => true],
    ], null, $this->outsider);

    $stats = ($this->stats)();

    expect($stats['ranking'])->toHaveCount(1)
        ->and($stats['ranking'][0]['id'])->toBe($this->miki->id)
        ->and($stats['ranking'][0]['total_plays'])->toBe(1)
        ->and($stats['companions'])->toBe([]);
});

test('un usuario sin autorizacion no recibe el ranking', function () {
    $this->actingAs($this->outsider)
        ->get('/group/statistics')
        ->assertForbidden();
});

test('el amigo autorizado recibe los colores y su identidad en el ranking', function () {
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => true],
    ]);

    $this->actingAs($this->friend)
        ->get('/group/statistics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupStatistics.ranking.0.name', 'Miki')
            ->where('groupStatistics.ranking.0.color', 'yellow')
            ->where('groupStatistics.ranking.0.is_me', true)
            ->where('groupStatistics.ranking.0.wins', 1)
        );
});

test('una marca individual antigua no suma victorias en partidas con resultado cooperativo', function () {
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => true],
    ], 'won');

    $stats = ($this->stats)();

    expect($stats['personal_wins'])->toBe(0)
        ->and($stats['recent_plays'][0]['is_winner'])->toBeFalse()
        ->and($stats['ranking'][0]['wins'])->toBe(0)
        ->and($stats['ranking'][0]['team_wins'])->toBe(1);
});

test('un ganador ajeno al grupo no altera el porcentaje de victorias', function () {
    $foreign = Player::create([
        'created_by' => $this->outsider->id,
        'name' => 'Ganador ajeno',
        'is_active' => true,
    ]);
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => false],
        $foreign->id => ['is_winner' => true],
    ]);
    $stats = ($this->stats)();
    expect($stats['ranking'][0]['known_results'])->toBe(0)
        ->and($stats['ranking'][0]['win_rate'])->toBeNull();
});

test('las victorias compartidas y cooperativas coinciden con el resumen personal', function () {
    $shared = [
        $this->miki->id => ['is_winner' => true],
        $this->miguel->id => ['is_winner' => true],
    ];
    ($this->recordPlay)($shared);
    ($this->recordPlay)([
        $this->miki->id => ['is_winner' => false],
        $this->miguel->id => ['is_winner' => true],
    ]);
    ($this->recordPlay)([$this->miki->id => ['is_winner' => false]]);
    ($this->recordPlay)($shared, 'won');
    ($this->recordPlay)($shared, 'lost');

    $stats = ($this->stats)();
    $players = collect($stats['ranking'])->keyBy('id');
    $me = $players->get($this->miki->id);
    $other = $players->get($this->miguel->id);

    expect($stats['total_plays'])->toBe(5)
        ->and($stats['unique_games'])->toBe(2)
        ->and($stats['personal_plays'])->toBe(5)
        ->and($stats['personal_wins'])->toBe(1)
        ->and($me['total_plays'])->toBe($stats['personal_plays'])
        ->and($me['wins'])->toBe($stats['personal_wins'])
        ->and($me['known_results'])->toBe(2)
        ->and($me['win_rate'])->toBe(50)
        ->and($me['team_wins'])->toBe(1)
        ->and($me['known_team_results'])->toBe(2)
        ->and($other['wins'])->toBe(2)
        ->and($other['win_rate'])->toBe(100);
});

test('una persona sin partidas no hereda los resultados de otros jugadores', function () {
    ($this->recordPlay)([$this->miguel->id => ['is_winner' => true]]);
    $stats = ($this->stats)();
    expect($stats['total_plays'])->toBe(1)
        ->and($stats['unique_games'])->toBe(1)
        ->and($stats['personal_plays'])->toBe(0)
        ->and($stats['personal_wins'])->toBe(0)
        ->and($stats['recent_plays'])->toBe([]);
});

test('el resumen no repite recuentos personales ni añade consultas al crecer el historial', function () {
    $service = app(GroupStatisticsService::class);
    $measure = function (int $expected) use ($service) {
        $db = DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $stats = $service->forGroup($this->owner->id, $this->miki);
            $queries = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }

        expect($stats['personal_plays'])->toBe($expected)
            ->and($stats['personal_wins'])->toBe($expected)
            ->and($stats['recent_plays'])->toHaveCount(min(10, $expected));

        return count($queries);
    };

    $players = [$this->miki->id => ['is_winner' => true]];
    ($this->recordPlay)($players);
    $before = $measure(1);
    foreach (range(1, 15) as $index) {
        $other = Player::create(['created_by' => $this->owner->id, 'name' => 'Jugador '.$index, 'is_active' => true]);
        ($this->recordPlay)($players + [$other->id => ['is_winner' => false]]);
    }
    expect($measure(16))->toBe($before)->toBeLessThanOrEqual(10);
});
