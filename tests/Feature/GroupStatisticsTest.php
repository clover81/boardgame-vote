<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->friend = User::factory()->create();
    $this->outsider = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->game = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);

    $this->play = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
        'notes' => 'Nota privada del organizador',
    ]);

    $this->play->players()->attach(
        $this->player->id,
        ['is_winner' => true]
    );

    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();
});

test('un amigo autorizado puede consultar estadisticas compartidas', function () {
    $this->actingAs($this->friend)
        ->get('/statistics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', true)
            ->missing('groupStatistics')
        );

    $this->get('/group/statistics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupStatistics.player_name', 'Miki')
            ->where('groupStatistics.total_plays', 1)
            ->where('groupStatistics.unique_games', 1)
            ->where('groupStatistics.personal_plays', 1)
            ->where('groupStatistics.personal_wins', 1)
            ->where('groupStatistics.top_games.0.times_played', 1)
            ->where('groupStatistics.recent_plays.0.is_winner', true)
            ->missing('groupStatistics.recent_plays.0.notes')
        );
});

test('una cuenta no vinculada no recibe estadisticas ajenas', function () {
    $this->actingAs($this->outsider)
        ->get('/statistics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', false)
            ->missing('groupStatistics')
        );
    $this->get('/group/statistics')->assertForbidden();
});

test('vincular el meeple no concede acceso automaticamente', function () {
    $this->friend->forceFill([
        'group_statistics_player_id' => null,
    ])->save();

    $this->actingAs($this->friend)
        ->get('/statistics')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', false)
            ->missing('groupStatistics')
        );
    $this->get('/group/statistics')->assertForbidden();
});

test('desvincular el jugador revoca el acceso', function () {
    $this->friend->forceFill([
        'profile_player_id' => null,
    ])->save();

    expect(
        app(GroupStatisticsService::class)
            ->forUser($this->friend->fresh())
    )->toBeNull();
});

test('desactivar el jugador impide consultar el grupo', function () {
    $this->player->update(['is_active' => false]);

    expect(
        app(GroupStatisticsService::class)
            ->forUser($this->friend->fresh())
    )->toBeNull();
});

test('las estadisticas excluyen partidas de otros propietarios', function () {
    Play::create([
        'created_by' => $this->outsider->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
    ]);

    $stats = app(GroupStatisticsService::class)
        ->forUser($this->friend);

    expect($stats['total_plays'])->toBe(1)
        ->and($stats['personal_plays'])->toBe(1);
});

test('el grupo incluye partidas sin el jugador vinculado', function () {
    Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
    ]);

    $stats = app(GroupStatisticsService::class)
        ->forUser($this->friend);

    expect($stats['total_plays'])->toBe(2)
        ->and($stats['personal_plays'])->toBe(1)
        ->and($stats['personal_wins'])->toBe(1);
});

test('las victorias de otros jugadores no cuentan como propias', function () {
    $otherPlayer = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Otro amigo',
        'is_active' => true,
    ]);

    $play = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
    ]);

    $play->players()->attach([
        $this->player->id => ['is_winner' => false],
        $otherPlayer->id => ['is_winner' => true],
    ]);

    $stats = app(GroupStatisticsService::class)
        ->forUser($this->friend);

    expect($stats['personal_plays'])->toBe(2)
        ->and($stats['personal_wins'])->toBe(1);
});

test('la actividad reciente solo contiene partidas del jugador vinculado', function () {
    Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
        'notes' => 'Informacion privada',
    ]);

    $stats = app(GroupStatisticsService::class)
        ->forUser($this->friend);

    expect($stats['recent_plays'])->toHaveCount(1)
        ->and($stats['recent_plays'][0]['id'])
        ->toBe($this->play->id);

    expect($stats['recent_plays'][0])
        ->not->toHaveKey('notes');
});

test('una cuenta no verificada no puede consultar el grupo', function () {
    $this->friend->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($this->friend)
        ->get('/statistics')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', false)
            ->missing('groupStatistics')
        );
    $this->get('/group/statistics')->assertForbidden();
});

test('los permisos de un jugador distinto no conceden acceso', function () {
    $otherPlayer = Player::create([
        'created_by' => $this->outsider->id,
        'name' => 'Jugador ajeno',
        'is_active' => true,
    ]);

    $this->friend->forceFill([
        'group_statistics_player_id' => $otherPlayer->id,
    ])->save();

    expect(
        app(GroupStatisticsService::class)
            ->forUser($this->friend->fresh())
    )->toBeNull();
});

test('una vinculacion ambigua no concede acceso a las estadisticas', function () {
    $anotherAccount = User::factory()->create();

    $anotherAccount->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->friend)
        ->get('/statistics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('groupStatistics')
            ->where('can_access_group', false)
        );

    $this->get('/group')->assertForbidden();
    $this->get('/group/activity')->assertForbidden();
});

test('los empates en el limite de los diez mas jugados se deciden por nombre', function () {
    // Doce juegos con una partida cada uno (más The White Castle), creados en
    // orden inverso al alfabético: el identificador no debe decidir.
    foreach (range(12, 1) as $n) {
        $game = Game::create([
            'name' => sprintf('Juego %02d', $n),
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
            'is_active' => true,
        ]);
        Play::create(['created_by' => $this->owner->id, 'game_id' => $game->id, 'played_at' => now()->toDateString()]);
    }

    $top = app(GroupStatisticsService::class)->forGroup($this->owner->id)['top_games'];

    expect(array_column($top, 'name'))->toBe([
        'Juego 01', 'Juego 02', 'Juego 03', 'Juego 04', 'Juego 05',
        'Juego 06', 'Juego 07', 'Juego 08', 'Juego 09', 'Juego 10',
    ]);
});
