<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Services\GroupCatalogLinks;
use App\Services\GroupStatisticsService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create(['email_verified_at' => null]);
    $this->friend = User::factory()->create();
    $this->outsider = User::factory()->create();
    $this->player = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Miki',
        'color' => 'yellow', 'is_active' => true,
    ]);
    $this->second = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Miguel',
        'color' => 'red', 'is_active' => true,
    ]);
    $this->foreign = Player::create([
        'created_by' => $this->outsider->id, 'name' => 'Ajeno',
        'is_active' => true,
    ]);
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();
    $game = Game::create([
        'name' => 'The White Castle', 'min_players' => 1,
        'max_players' => 4, 'game_mode' => 'competitive',
    ]);
    foreach ([[$this->owner, $this->player], [$this->owner, $this->second], [$this->outsider, $this->foreign]] as [$owner, $player]) {
        $play = Play::create([
            'created_by' => $owner->id, 'game_id' => $game->id,
            'played_at' => now()->toDateString(), 'notes' => 'Privado',
        ]);
        $play->players()->attach($player->id, ['is_winner' => true]);
    }
    foreach ([[$this->owner, $this->player, 'Invitación Miki', 'open'], [$this->owner, $this->second, 'Invitación Miguel', 'open'], [$this->owner, $this->second, 'Borrador', 'draft'], [$this->outsider, $this->foreign, 'Ajena', 'open']] as [$owner, $player, $name, $status]) {
        $meetup = Meetup::create([
            'created_by' => $owner->id, 'name' => $name, 'status' => $status,
            'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(),
        ]);
        $meetup->invitations()->create([
            'player_id' => $player->id, 'display_name' => $player->name,
            'first_game' => 'yes', 'responded_at' => now(),
            'comment' => 'Privado',
        ]);
    }
    foreach ([[$this->owner, $this->player], [$this->owner, $this->second], [$this->outsider, $this->foreign]] as [$owner, $player]) {
        $poll = Poll::create([
            'created_by' => $owner->id, 'name' => 'Votación '.$player->name,
            'token' => bin2hex(random_bytes(16)), 'status' => 'closed',
            'single_choice' => true,
        ]);
        $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
    }
});

test('el organizador sin vinculo ni verificacion consulta solo su propio grupo', function () {
    $this->actingAs($this->owner)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_access_group', true)
            ->where('groupView.is_owner', true)
            ->where('groupView.preview_player_id', null)
            ->has('groupView.players', 2)
            ->where('plays.total', 2)
            ->where('plays.data.0.players.0.is_me', false)
            ->missing('plays.data.0.notes'));
    $this->get('/group?scope=mine')->assertInertia(fn (Assert $page) => $page
        ->where('filters.scope', 'all')->where('plays.total', 2));
    $this->get('/group/statistics')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('group/statistics')
        ->where('groupStatistics.total_plays', 2)
        ->where('groupStatistics.unique_games', 1)
        ->has('groupStatistics.ranking', 2)
        ->where('groupStatistics.ranking.0.is_me', false)
        ->has('groupStatistics.recent_plays', 2)
        ->where('groupStatistics.companions', []));
    $this->get('/group/activity')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('upcoming', 3)
        ->where('upcoming.0.responded_count', 1)
        ->where('upcoming.0.invitations_count', 1)
        ->missing('upcoming.0.public_token')
        ->missing('upcoming.0.comment')
        ->has('polls', 2));
    $this->get('/statistics')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('statistics/index')->missing('groupStatistics'));
});

test('las partidas canceladas ya no aparecen en la agenda del grupo', function () {
    $meetup = Meetup::query()->where('name', 'Invitación Miki')->sole();
    $meetup->update(['status' => 'cancelled']);

    $this->actingAs($this->owner)
        ->get('/group/activity')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcoming', 2)
            ->where('upcoming.0.name', 'Invitación Miguel'));
    $this->get(route('meetups.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetups.2.name', 'Invitación Miki')
            ->where('meetups.2.status', 'cancelled'));
});

test('la vista previa conserva la identidad del organizador y muestra solo la actividad del jugador', function () {
    $query = '?preview_player_id='.$this->player->id;
    $this->actingAs($this->owner)->get('/group'.$query.'&scope=mine')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupView.preview_player_id', $this->player->id)
            ->where('groupView.player_name', 'Miki')
            ->where('auth.user.id', $this->owner->id)
            ->where('plays.total', 1)
            ->where('plays.data.0.players.0.is_me', true));
    $this->get('/group/statistics'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('groupStatistics.player_name', 'Miki')
        ->where('groupStatistics.total_plays', 2)
        ->where('groupStatistics.personal_plays', 1)
        ->where('groupStatistics.personal_wins', 1)
        ->has('groupStatistics.recent_plays', 1));
    $this->get('/group/activity'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('upcoming', 1)->where('upcoming.0.name', 'Invitación Miki')
        ->missing('upcoming.0.invitations_count')
        ->has('polls', 1)->where('polls.0.name', 'Votación Miki'));
    $this->assertAuthenticatedAs($this->owner);
    expect($this->owner->fresh()->profile_player_id)->toBeNull();
    expect($this->owner->fresh()->group_statistics_player_id)->toBeNull();
});

test('la previsualizacion no permite elegir jugadores ajenos ni inactivos', function () {
    $this->second->update(['is_active' => false]);
    $this->actingAs($this->owner);
    foreach (['/group', '/group/activity', '/group/statistics'] as $path) {
        $this->get($path.'?preview_player_id='.$this->foreign->id)->assertNotFound();
        $this->get($path.'?preview_player_id='.$this->second->id)->assertNotFound();
    }
});

test('los amigos conservan el acceso original y no pueden seleccionar otro jugador', function () {
    $this->actingAs($this->friend)->get('/group/statistics')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupView.is_owner', false)
            ->where('groupView.players', [])
            ->where('groupStatistics.player_name', 'Miki'));
    foreach (['/group', '/group/activity', '/group/statistics'] as $path) {
        $this->get($path.'?preview_player_id='.$this->second->id)->assertForbidden();
    }
    $this->friend->forceFill(['group_statistics_player_id' => null])->save();
    $this->actingAs($this->friend->fresh())->get('/group/statistics')->assertForbidden();
});

test('una cuenta con jugadores propios no puede elegir el grupo de otro propietario', function () {
    $this->actingAs($this->outsider)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupView.is_owner', true)
            ->where('plays.total', 1)
            ->where('plays.data.0.players.0.name', 'Ajeno'));
    $this->get('/group/statistics?preview_player_id='.$this->player->id)->assertNotFound();
});

test('la nueva ruta de estadisticas requiere autenticacion y un grupo autorizado', function () {
    $this->get('/group/statistics')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/group/statistics')->assertForbidden();
});

test('la vista previa y el acceso real del amigo devuelven las mismas estadisticas', function () {
    $actual = app(GroupStatisticsService::class)
        ->forUser($this->friend);
    expect($actual)->not->toBeNull();
    $this->actingAs($this->owner)
        ->get('/group/statistics?preview_player_id='.$this->player->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('groupStatistics', $actual));
    $this->actingAs($this->friend)
        ->get('/group/statistics')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('groupStatistics', $actual));
});

test('un amigo con jugadores propios no conserva el acceso ajeno tras revocar el permiso', function () {
    Player::create([
        'created_by' => $this->friend->id, 'name' => 'Jugador propio', 'is_active' => true,
    ]);
    $this->actingAs($this->friend)->get('/group')->assertInertia(fn (Assert $page) => $page
        ->where('groupView.is_owner', false)->where('plays.total', 2));
    // La revocación se guarda desde otra instancia, sin refrescar la cuenta autenticada.
    $this->friend->fresh()->forceFill(['group_statistics_player_id' => null])->save();
    $this->get('/group')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('groupView.is_owner', true)->where('plays.total', 0)
        ->where('groupView.players.0.name', 'Jugador propio'));
    $this->get('/group/statistics?preview_player_id='.$this->player->id)->assertNotFound();
});

test('las fichas publicas se enlazan solo para juegos activos de colecciones publicas del grupo', function () {
    $this->owner->forceFill(['catalog_share_token' => (string) Str::uuid()])->save();
    $collection = GameCollection::forceCreate([
        'created_by' => $this->owner->id, 'name' => 'Colección del grupo', 'is_public' => true,
    ]);
    $game = Game::where('name', 'The White Castle')->firstOrFail();
    $game->update(['is_active' => true]);
    $game->collections()->attach($collection->id);
    $url = route('catalog.games.show', [$this->owner->catalog_share_token, $game->id], false);

    $this->actingAs($this->friend)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('plays.data.0.game.catalog_url', $url));
    $this->get('/group/statistics')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('groupStatistics.top_games.0.catalog_url', $url)
        ->where('groupStatistics.recent_plays.0.catalog_url', $url));
    $poll = Poll::query()->where('created_by', $this->owner->id)
        ->where('name', 'Votación Miki')->firstOrFail();
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    $poll->participants()->firstOrFail()->votes()->create([
        'poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1,
    ]);
    $this->get('/group/activity')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('polls.0.winner.catalog_url', $url));
    $this->get($url)->assertOk();
    $this->actingAs($this->owner)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('plays.data.0.game.catalog_url', $url));

    $collection->forceFill(['is_public' => false])->save();
    $this->actingAs($this->friend)->get('/group')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('plays.data.0.game.catalog_url', null));
    $this->get($url)->assertNotFound();
});

test('los enlaces del catalogo respetan propietario estado y token', function () {
    $game = Game::where('name', 'The White Castle')->firstOrFail();
    $game->update(['is_active' => true]);
    $collection = GameCollection::forceCreate([
        'created_by' => $this->outsider->id, 'name' => 'Colección ajena', 'is_public' => true,
    ]);
    $game->collections()->attach($collection->id);
    $this->owner->forceFill(['catalog_share_token' => (string) Str::uuid()])->save();
    $links = app(GroupCatalogLinks::class);
    expect($links->forGames($this->owner->id, [$game->id]))->toBe([]);
    $collection->update(['created_by' => $this->owner->id]);
    expect($links->forGames($this->owner->id, [$game->id]))->toHaveKey($game->id);
    $game->update(['is_active' => false]);
    expect($links->forGames($this->owner->id, [$game->id]))->toBe([]);
    $game->update(['is_active' => true]);
    $this->owner->forceFill(['catalog_share_token' => null])->save();
    expect($links->forGames($this->owner->id, [$game->id]))->toBe([]);
});
