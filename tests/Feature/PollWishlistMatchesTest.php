<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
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
            'matches' => [['game_id' => $this->azul->id, 'interested' => 1]],
        ]);

    // Sin listas compartidas: nada que mostrar, como hasta ahora.
    $carla = ($this->player)('Carla', false, [$this->azul]);
    ($this->matches)([$bea, $carla], [$this->collection])
        ->assertExactJson(['shared_lists' => 0, 'matches' => []]);
});

test('the organizer own list counts and a player with several accounts does not', function () {
    $me = Player::create(['created_by' => $this->owner->id, 'name' => 'Yo', 'is_active' => true]);
    $this->owner->forceFill(['profile_player_id' => $me->id, 'share_wishlist' => false])->save();
    ($this->wish)($this->owner, [$this->cascadia]);

    $shared = ($this->player)('Compartida', true, [$this->azul]);
    User::factory()->create(['profile_player_id' => $shared->id, 'share_wishlist' => true]);

    ($this->matches)([$me, $shared], [$this->collection])
        ->assertExactJson([
            'shared_lists' => 1,
            'matches' => [['game_id' => $this->cascadia->id, 'interested' => 1]],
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
