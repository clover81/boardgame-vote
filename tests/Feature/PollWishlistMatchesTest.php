<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use App\Support\PollCreatePage;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->collection = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Casa', 'is_default' => true]);
    $this->other = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Club', 'is_default' => false]);

    $game = fn (string $name, array $attributes = []) => Game::create([
        'name' => $name, 'min_players' => 2, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true, ...$attributes,
    ]);
    $this->azul = $game('Azul');
    $this->cascadia = $game('Cascadia');
    $this->dixit = $game('Dixit');
    $this->collection->games()->attach([$this->azul->id, $this->cascadia->id]);
    $this->other->games()->attach([$this->azul->id, $this->dixit->id]);

    // Jugadores del organizador, con o sin cuenta enlazada.
    $this->player = fn (string $name, ?bool $shares = null, array $wishlist = []) => tap(
        Player::create(['created_by' => $this->owner->id, 'name' => $name, 'is_active' => true]),
        function (Player $player) use ($shares, $wishlist) {
            if ($shares === null) {
                return;
            }
            $account = User::factory()->create(['profile_player_id' => $player->id, 'share_wishlist' => $shares]);
            ($this->wish)($account, $wishlist);
        },
    );
    $this->wish = function (User $account, array $games) {
        foreach ($games as $game) {
            DB::table('game_wishlist_items')->insert(['user_id' => $account->id, 'game_id' => $game->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    };
    $this->matches = fn (array $players, array $collections, ?User $as = null) => $this->actingAs($as ?? $this->owner)
        ->getJson(route('polls.wishlist-matches', [
            'player_ids' => collect($players)->pluck('id')->all(),
            'collection_ids' => collect($collections)->pluck('id')->all(),
        ]));
});

test('counts the selected players who share a list with each game', function () {
    $ana = ($this->player)('Ana', true, [$this->azul, $this->cascadia]);
    $bea = ($this->player)('Bea', true, [$this->azul]);
    $carla = ($this->player)('Carla');

    ($this->matches)([$ana, $bea, $carla], [$this->collection])
        ->assertOk()
        ->assertExactJson([
            'shared_lists' => 2,
            'own_list' => false,
            'matches' => [
                ['game_id' => $this->azul->id, 'interested' => 2],
                ['game_id' => $this->cascadia->id, 'interested' => 1],
            ],
        ]);
});

test('private lists are neither counted nor revealed', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', false, [$this->azul, $this->cascadia]);

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertOk()
        ->assertExactJson([
            'shared_lists' => 1,
            'own_list' => false,
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);

    // Sin listas compartidas: nada que mostrar, como hasta ahora.
    $carla = ($this->player)('Carla', false, [$this->azul]);
    ($this->matches)([$bea, $carla], [$this->collection])
        ->assertExactJson(['shared_lists' => 0, 'own_list' => false, 'matches' => []]);
});

test('the organizer list counts through «¿Eres tú?» only when that player is selected', function () {
    $me = Player::create(['created_by' => $this->owner->id, 'name' => 'Yo', 'is_active' => true]);
    ($this->wish)($this->owner, [$this->cascadia]);
    $ana = ($this->player)('Ana', true, [$this->azul, $this->cascadia]);
    $bea = ($this->player)('Bea');

    // Sin marcar «¿Eres tú?», el organizador no es ningún participante.
    ($this->matches)([$me, $ana], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 1,
            'own_list' => false,
            'matches' => [
                ['game_id' => $this->azul->id, 'interested' => 1],
                ['game_id' => $this->cascadia->id, 'interested' => 1],
            ],
        ]);

    // El mecanismo real: el organizador marca su jugador.
    $this->actingAs($this->owner)->post(route('players.self.store', $me))->assertRedirect();
    expect($this->owner->fresh()->self_player_id)->toBe($me->id)
        ->and($this->owner->fresh()->profile_player_id)->toBeNull();

    ($this->matches)([$me, $ana], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 2,
            'own_list' => true,
            'matches' => [
                ['game_id' => $this->azul->id, 'interested' => 1],
                ['game_id' => $this->cascadia->id, 'interested' => 2],
            ],
        ]);

    // Su lista solo cuenta si su jugador participa.
    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertJsonPath('shared_lists', 1)
        ->assertJsonPath('own_list', false)
        ->assertJsonPath('matches.1', ['game_id' => $this->cascadia->id, 'interested' => 1]);

    // Una cuenta enlazada a su propio jugador no duplica su lista.
    $twin = User::factory()->create(['profile_player_id' => $me->id, 'share_wishlist' => true]);
    ($this->wish)($twin, [$this->cascadia]);
    ($this->matches)([$me, $ana], [$this->collection])
        ->assertJsonPath('shared_lists', 2)
        ->assertJsonPath('own_list', true)
        ->assertJsonPath('matches.1', ['game_id' => $this->cascadia->id, 'interested' => 2]);
});

test('a player with several linked accounts does not count', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $shared = ($this->player)('Compartida', true, [$this->azul]);
    User::factory()->create(['profile_player_id' => $shared->id, 'share_wishlist' => true]);

    ($this->matches)([$ana, $shared], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 1,
            'own_list' => false,
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);
});

test('accounts without a verified email do not count', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', true, [$this->azul, $this->cascadia]);
    User::query()->where('profile_player_id', $bea->id)->update(['email_verified_at' => null]);

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 1,
            'own_list' => false,
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);
});

test('the friend can stop sharing and the list stops counting', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', true, [$this->azul]);
    $account = User::query()->where('profile_player_id', $bea->id)->firstOrFail();

    ($this->matches)([$ana, $bea], [$this->collection])->assertJsonPath('matches.0.interested', 2);

    $this->actingAs($account)->put(route('wishlist.sharing.update'), ['shared' => false])->assertRedirect();

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 1,
            'own_list' => false,
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);
});

test('unlinking withdraws sharing and a new organizer needs a new permission', function () {
    $links = app(PlayerAccountLinkService::class);
    $friend = User::factory()->create(['email' => 'amiga@example.test']);
    ($this->wish)($friend, [$this->azul]);
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea');

    // Se vincula con el primer organizador y decide compartir.
    $links->accept($friend, $links->invite($this->owner, $bea, 'amiga@example.test', false));
    $this->actingAs($friend->fresh())->put(route('wishlist.sharing.update'), ['shared' => true])->assertRedirect();
    ($this->matches)([$ana, $bea], [$this->collection])->assertJsonPath('matches.0.interested', 2);

    // Al desvincularla, el permiso se retira.
    $links->unlink($this->owner, $bea);
    expect($friend->fresh()->share_wishlist)->toBeFalse();
    ($this->matches)([$ana, $bea], [$this->collection])->assertJsonPath('matches.0.interested', 1);

    // Otro organizador la vincula: su lista no se comparte hasta que lo decida.
    $second = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $second->id, 'name' => 'Otra', 'is_default' => true]);
    $collection->games()->attach($this->azul->id);
    $cris = Player::create(['created_by' => $second->id, 'name' => 'Cris', 'is_active' => true]);
    $dani = Player::create(['created_by' => $second->id, 'name' => 'Dani', 'is_active' => true]);
    $links->accept($friend->fresh(), $links->invite($second, $dani, 'amiga@example.test', false));
    expect($friend->fresh()->share_wishlist)->toBeFalse();
    ($this->matches)([$cris, $dani], [$collection], $second)->assertExactJson(['shared_lists' => 0, 'own_list' => false, 'matches' => []]);

    // Aunque el permiso quedara activado (p. ej. por el borrado del jugador
    // anterior), una vinculación nueva empieza sin compartir.
    $links->unlink($second, $dani);
    $friend->forceFill(['share_wishlist' => true])->save();
    $links->accept($friend->fresh(), $links->invite($second, $dani, 'amiga@example.test', false));
    expect($friend->fresh()->share_wishlist)->toBeFalse();
});

test('only games compatible with the number of participants are counted', function () {
    $solo = Game::create(['name' => 'Solitario', 'min_players' => 1, 'max_players' => 1, 'game_mode' => 'solo', 'is_active' => true]);
    $party = Game::create(['name' => 'Fiesta', 'min_players' => 4, 'max_players' => 8, 'game_mode' => 'party', 'is_active' => true]);
    $this->collection->games()->attach([$solo->id, $party->id]);
    $ana = ($this->player)('Ana', true, [$solo, $party, $this->azul]);
    $bea = ($this->player)('Bea', true, [$party]);

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 2,
            'own_list' => false,
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);

    $carla = ($this->player)('Carla');
    $dani = ($this->player)('Dani');
    ($this->matches)([$ana, $bea, $carla, $dani], [$this->collection])
        ->assertJsonPath('matches', [
            ['game_id' => $this->azul->id, 'interested' => 1],
            ['game_id' => $party->id, 'interested' => 2],
        ]);
});

test('matches follow the selected participants', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', true, [$this->azul]);
    $carla = ($this->player)('Carla', true, []);

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertJsonPath('matches.0.interested', 2);
    ($this->matches)([$ana, $carla], [$this->collection])
        ->assertJsonPath('shared_lists', 2)
        ->assertJsonPath('matches.0.interested', 1);
});

test('matches follow the selected collections, once per game and only active games', function () {
    $ana = ($this->player)('Ana', true, [$this->azul, $this->dixit, $this->cascadia]);
    $bea = ($this->player)('Bea', true, [$this->azul]);

    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertJsonPath('matches', [
            ['game_id' => $this->azul->id, 'interested' => 2],
            ['game_id' => $this->cascadia->id, 'interested' => 1],
        ]);
    ($this->matches)([$ana, $bea], [$this->other])
        ->assertJsonPath('matches', [
            ['game_id' => $this->azul->id, 'interested' => 2],
            ['game_id' => $this->dixit->id, 'interested' => 1],
        ]);
    // Azul está en las dos colecciones: sigue contando dos personas, no cuatro.
    ($this->matches)([$ana, $bea], [$this->collection, $this->other])
        ->assertJsonPath('matches.0', ['game_id' => $this->azul->id, 'interested' => 2])
        ->assertJsonCount(3, 'matches');

    $this->cascadia->update(['is_active' => false]);
    ($this->matches)([$ana, $bea], [$this->collection])
        ->assertJsonCount(1, 'matches');
});

test('only the organizer players and collections are accepted', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', true, [$this->azul]);
    $stranger = User::factory()->create();
    $foreignPlayer = Player::create(['created_by' => $stranger->id, 'name' => 'Ajeno', 'is_active' => true]);
    $foreignCollection = GameCollection::create(['created_by' => $stranger->id, 'name' => 'Ajena', 'is_default' => true]);

    ($this->matches)([$ana, $foreignPlayer], [$this->collection])->assertJsonValidationErrors('player_ids.1');
    ($this->matches)([$ana, $bea], [$foreignCollection])->assertJsonValidationErrors('collection_ids');
    // Otro organizador no puede consultar los jugadores de este.
    ($this->matches)([$ana, $bea], [$this->collection], $stranger)->assertJsonValidationErrors(['player_ids.0', 'player_ids.1']);
    ($this->matches)([$ana], [$this->collection])->assertJsonValidationErrors('player_ids');

    auth()->logout();
    $this->getJson(route('polls.wishlist-matches', ['player_ids' => [$ana->id, $bea->id], 'collection_ids' => [$this->collection->id]]))
        ->assertUnauthorized();
});

test('the first and second game of a session get their own matches', function () {
    $ana = ($this->player)('Ana', true, [$this->azul]);
    $bea = ($this->player)('Bea', true, [$this->cascadia]);
    $carla = ($this->player)('Carla', true, [$this->cascadia]);
    $meetup = Meetup::create([
        'created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(),
        'status' => 'open', 'has_second_game' => true, 'notify_by_email' => false,
    ]);
    foreach ([[$ana, 'yes', 'no'], [$bea, 'yes', 'yes'], [$carla, 'no', 'yes']] as [$player, $first, $second]) {
        $meetup->invitations()->create([
            'player_id' => $player->id, 'display_name' => $player->name,
            'first_game' => $first, 'second_game' => $second, 'responded_at' => now(),
        ]);
    }

    // Cada turno parte de los invitados que han confirmado ese juego.
    $slotPlayers = fn (int $slot) => Player::query()
        ->whereKey(PollCreatePage::meetupSource($meetup, $slot, $this->owner->id)['player_ids'])
        ->get()
        ->all();

    ($this->matches)($slotPlayers(1), [$this->collection])->assertJsonPath('matches', [
        ['game_id' => $this->azul->id, 'interested' => 1],
        ['game_id' => $this->cascadia->id, 'interested' => 1],
    ]);
    ($this->matches)($slotPlayers(2), [$this->collection])->assertJsonPath('matches', [
        ['game_id' => $this->cascadia->id, 'interested' => 2],
    ]);
});

test('the number of queries does not grow with the players', function () {
    $few = collect(range(1, 2))->map(fn ($i) => ($this->player)("A{$i}", true, [$this->azul]));
    $many = collect(range(1, 8))->map(fn ($i) => ($this->player)("B{$i}", true, [$this->azul, $this->cascadia]));

    $count = function ($players) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->matches)($players->all(), [$this->collection])->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($count($many))->toBe($count($few));
});
