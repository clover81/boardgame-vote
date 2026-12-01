<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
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

    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->game = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->otherGame = Game::create([
        'name' => 'Maracaibo',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->play = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => '2026-11-28',
        'notes' => 'Nota privada',
    ]);

    $this->play->players()->attach(
        $this->player->id,
        ['is_winner' => true]
    );

    Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->otherGame->id,
        'played_at' => '2026-11-21',
    ]);

    Play::create([
        'created_by' => $this->outsider->id,
        'game_id' => $this->game->id,
        'played_at' => '2026-11-30',
        'notes' => 'Historial ajeno',
    ]);
});

test('el amigo autorizado ve el historial compartido', function () {
    $this->actingAs($this->friend)
        ->get('/group')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('group/index')
            ->where('can_access_group', true)
            ->where('plays.total', 2)
            ->where('plays.data.0.game.name', 'The White Castle')
            ->where('plays.data.0.players.0.name', 'Miki')
            ->where('plays.data.0.players.0.is_me', true)
            ->where('plays.data.0.players.0.is_winner', true)
            ->missing('plays.data.0.notes')
            ->missing('plays.data.0.poll_id')
            ->missing('plays.data.0.created_by')
        );
});

test('el filtro personal solo muestra partidas propias del grupo', function () {
    $this->actingAs($this->friend)
        ->get('/group?scope=mine')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plays.total', 1)
            ->where('plays.data.0.id', $this->play->id)
        );
});

test('la busqueda solo devuelve juegos del grupo autorizado', function () {
    $this->actingAs($this->friend)
        ->get('/group?q=Castle')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plays.total', 1)
            ->where('plays.data.0.id', $this->play->id)
        );
});

test('una cuenta ajena no puede consultar el historial', function () {
    $this->actingAs($this->outsider)
        ->get('/group')
        ->assertForbidden();

    $this->get('/statistics')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', false)
        );
});

test('retirar el permiso impide acceder al historial', function () {
    $this->friend->forceFill([
        'group_statistics_player_id' => null,
    ])->save();

    $this->actingAs($this->friend->fresh())
        ->get('/group')
        ->assertForbidden();
});

test('una cuenta no verificada no puede consultar el historial', function () {
    $this->friend->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($this->friend->fresh())
        ->get('/group')
        ->assertForbidden();
});

test('un amigo autorizado sigue sin poder editar partidas ajenas', function () {
    $this->actingAs($this->friend)
        ->get('/plays/'.$this->play->id.'/edit')
        ->assertForbidden();
});

test('el historial compartido requiere autenticacion', function () {
    $this->get('/group')
        ->assertRedirect(route('login'));
});

test('el historial pagina sin perder el filtro', function () {
    for ($i = 0; $i < 25; $i++) {
        $play = Play::create([
            'created_by' => $this->owner->id,
            'game_id' => $this->game->id,
            'played_at' => '2026-11-29',
        ]);

        $play->players()->attach($this->player->id);
    }

    $this->actingAs($this->friend)
        ->get('/group?scope=mine&page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plays.total', 26)
            ->where('plays.current_page', 2)
            ->has('plays.data', 6)
            ->where('filters.scope', 'mine')
        );
});
