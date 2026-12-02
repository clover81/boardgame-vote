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

test('el historial acota la página al último resultado de la búsqueda', function () {
    foreach (range(1, 21) as $day) {
        Play::create([
            'created_by' => $this->owner->id,
            'game_id' => $this->game->id,
            'played_at' => sprintf('2026-10-%02d', $day),
        ]);
    }

    $this->actingAs($this->friend)
        ->get('/group?q=Castle&page=999')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'Castle')
            ->where('plays.current_page', 2)
            ->where('plays.last_page', 2)
            ->where('plays.total', 22)
            ->where('plays.data.0.played_at', '2026-10-02')
            ->where('plays.data.1.played_at', '2026-10-01')
            ->has('plays.data', 2)
            ->where('plays.next_page_url', null)
        );

    $this->get('/group?q=Inexistente&page=999')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plays.current_page', 1)
            ->where('plays.last_page', 1)
            ->where('plays.total', 0)
            ->where('plays.data', [])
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

test('los filtros de fecha jugador y juego se combinan dentro del grupo', function () {
    $past = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => '2025-11-28',
    ]);
    $past->players()->attach($this->player->id);
    $december = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->game->id,
        'played_at' => '2026-12-01',
    ]);
    $december->players()->attach($this->player->id);
    $this->actingAs($this->friend)
        ->get('/group?year=2026&month=11&q=Castle&filter_player_id='.$this->player->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plays.total', 1)
            ->where('plays.data.0.id', $this->play->id)
            ->where('filters.year', 2026)
            ->where('filters.month', 11)
            ->where('filters.filter_player_id', $this->player->id)
            ->where('filterOptions.years', [2026, 2025])
        );
    $this->get('/group?month=11&filter_player_id='.$this->player->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('plays.total', 2));
});

test('el filtro de jugador no permite acceder a jugadores ajenos ni revela jugadores sin historial', function () {
    $foreign = Player::create([
        'created_by' => $this->outsider->id, 'name' => 'Ajeno', 'is_active' => true,
    ]);
    $unused = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Sin partidas', 'is_active' => true,
    ]);
    $this->actingAs($this->friend)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('filterOptions.players', 1)
            ->where('filterOptions.players.0.id', $this->player->id));
    foreach ([$foreign, $unused] as $player) {
        $this->get('/group?filter_player_id='.$player->id)->assertNotFound();
    }
});

test('los filtros se conservan al paginar y en la vista previa', function () {
    for ($i = 0; $i < 21; $i++) {
        $play = Play::create([
            'created_by' => $this->owner->id,
            'game_id' => $this->game->id,
            'played_at' => '2026-11-29',
        ]);
        $play->players()->attach($this->player->id);
    }
    $url = '/group?scope=mine&year=2026&month=11&filter_player_id='.$this->player->id
        .'&preview_player_id='.$this->player->id;
    $response = $this->actingAs($this->owner)->get($url)->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('plays.total', 22)
        ->where('plays.next_page_url', function ($url) {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            return ($params['year'] ?? null) === '2026'
                && ($params['month'] ?? null) === '11'
                && ($params['filter_player_id'] ?? null) === (string) $this->player->id
                && ($params['preview_player_id'] ?? null) === (string) $this->player->id
                && ($params['scope'] ?? null) === 'mine';
        }));
    $this->get($url.'&page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('plays.current_page', 2)->has('plays.data', 2));
});

test('el historial valida los valores de fecha y jugador', function () {
    $this->actingAs($this->friend)->getJson('/group?year=0&month=13&filter_player_id=-1')
        ->assertUnprocessable()->assertJsonValidationErrors(['year', 'month', 'filter_player_id']);
});

// Un dato antiguo inconsistente no debe mezclar victorias cooperativas e individuales.
test('el historial cooperativo no muestra trofeos individuales aunque exista un ganador antiguo', function () {
    $this->play->update(['team_result' => 'won']);

    $this->actingAs($this->friend)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plays.data.0.team_result', 'won')
            ->where('plays.data.0.players.0.is_winner', false));
});
