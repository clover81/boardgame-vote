<?php

use App\Actions\Collections\FirstCollection;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function firstGamePayload(array $overrides = []): array
{
    return [
        'name' => 'Carcassonne',
        'min_players' => 2,
        'max_players' => 5,
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [],
        'collection_ids' => [],
        'first_collection' => true,
        ...$overrides,
    ];
}

test('the first game of an account without collections creates its personal collection', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('games.store'), firstGamePayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.index'));

    $collection = GameCollection::query()->where('created_by', $user->id)->sole();
    expect($collection->name)->toBe(FirstCollection::NAME)
        ->and($collection->is_default)->toBeTrue()
        ->and(Game::query()->sole()->collections->modelKeys())->toBe([$collection->id]);
});

test('later games reuse the personal collection instead of creating another', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    // Dos pestañas abiertas sin colecciones: la segunda se envía después.
    $this->post(route('games.store'), firstGamePayload())->assertSessionHasNoErrors();
    $this->post(route('games.store'), firstGamePayload(['name' => 'Azul']))->assertSessionHasNoErrors();

    $collection = GameCollection::query()->where('created_by', $user->id)->sole();
    expect($collection->games()->pluck('name')->sort()->values()->all())->toBe(['Azul', 'Carcassonne']);
});

// Comprueba el respaldo por índice único con una sola conexión. La carrera
// real, con dos conexiones MySQL, está en tests/Concurrency/first-collection.php.
test('if the personal collection appears just before inserting it, the game uses it', function () {
    $user = User::factory()->create();
    $raced = false;

    // Justo después de comprobar que no tiene ninguna, otra pestaña la
    // crea y la confirma: el índice único frena este intento.
    DB::listen(function ($query) use (&$raced, $user) {
        // Comillas de SQLite o de MySQL.
        if ($raced || preg_match('/^select [`"]id[`"], [`"]name[`"] from [`"]game_collections[`"]/', $query->sql) !== 1) {
            return;
        }
        $raced = true;
        DB::table('game_collections')->insert([
            'created_by' => $user->id,
            'name' => FirstCollection::NAME,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($user)->post(route('games.store'), firstGamePayload())
        ->assertSessionHasNoErrors();

    expect($raced)->toBeTrue();
    $collection = GameCollection::query()->where('created_by', $user->id)->sole();
    expect(Game::query()->sole()->collections->modelKeys())->toBe([$collection->id]);
});

test('without the notice an account without collections still has to choose one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('games.store'), firstGamePayload(['first_collection' => false]))
        ->assertSessionHasErrors(['collection_ids' => 'El campo colecciones es obligatorio.']);

    $this->assertDatabaseCount('game_collections', 0);
    $this->assertDatabaseCount('games', 0);
});

test('an account that already has other collections must choose and nothing is saved', function () {
    $user = User::factory()->create();
    GameCollection::create(['created_by' => $user->id, 'name' => 'Casa']);

    $this->actingAs($user)->post(route('games.store'), firstGamePayload())
        ->assertSessionHasErrors(['collection_ids' => 'Ya tienes colecciones. Elige en cuál guardar el juego.']);

    expect(GameCollection::query()->pluck('name')->all())->toBe(['Casa']);
    $this->assertDatabaseCount('games', 0);
    $this->assertDatabaseCount('game_collection_game', 0);
});

test('accounts with collections keep the usual validation and ownership checks', function () {
    $user = User::factory()->create();
    $own = GameCollection::create(['created_by' => $user->id, 'name' => 'Casa']);
    $foreign = GameCollection::create(['created_by' => User::factory()->create()->id, 'name' => 'Ajena']);
    $this->actingAs($user);

    $this->post(route('games.store'), firstGamePayload(['first_collection' => false]))
        ->assertSessionHasErrors('collection_ids');
    $this->post(route('games.store'), firstGamePayload(['collection_ids' => [$foreign->id]]))
        ->assertSessionHasErrors(['collection_ids' => 'Alguna colección seleccionada no te pertenece.']);
    $this->post(route('games.store'), firstGamePayload(['collection_ids' => [$own->id]]))
        ->assertSessionHasNoErrors();

    expect(GameCollection::query()->count())->toBe(2)
        ->and(Game::query()->sole()->collections->modelKeys())->toBe([$own->id]);
});

test('a game that fails validation does not leave an empty personal collection', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('games.store'), firstGamePayload(['bgg_expansion_ids' => [5]]))
        ->assertSessionHasErrors('bgg_expansion_ids');

    $this->assertDatabaseCount('game_collections', 0);
});

test('adding a game already in the catalog creates the personal collection too', function () {
    $user = User::factory()->create();
    $game = Game::create([
        'name' => 'The White Castle',
        'bgg_id' => 371942,
        'min_players' => 1,
        'max_players' => 4,
    ]);
    $game->collections()->attach(GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección de Ana',
    ]));
    $this->actingAs($user);

    $this->post(route('games.collections.attach', $game), ['collection_ids' => []])
        ->assertSessionHasErrors('collection_ids');
    $this->assertDatabaseMissing('game_collections', ['created_by' => $user->id]);

    $this->post(route('games.collections.attach', $game), ['collection_ids' => [], 'first_collection' => true])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('games.show', $game))
        ->assertSessionHas('success', 'Juego añadido a «Mi colección».');

    $collection = GameCollection::query()->where('created_by', $user->id)->sole();
    expect($collection->name)->toBe(FirstCollection::NAME)
        ->and($game->collections()->pluck('game_collections.id'))->toContain($collection->id);
});

test('adding a catalog game with other collections still requires choosing one', function () {
    $user = User::factory()->create();
    GameCollection::create(['created_by' => $user->id, 'name' => 'Casa']);
    $game = Game::create(['name' => 'Azul', 'bgg_id' => 230802, 'min_players' => 2, 'max_players' => 4]);

    $this->actingAs($user)
        ->post(route('games.collections.attach', $game), ['collection_ids' => [], 'first_collection' => true])
        ->assertSessionHasErrors(['collection_ids' => 'Ya tienes colecciones. Elige en cuál guardar el juego.']);

    expect(GameCollection::query()->pluck('name')->all())->toBe(['Casa']);
    $this->assertDatabaseCount('game_collection_game', 0);
});

test('visiting the screens of a new account does not create collections', function (string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route($route))->assertOk();

    $this->assertDatabaseCount('game_collections', 0);
})->with(['dashboard', 'games.index', 'games.create', 'collections.index', 'polls.create', 'plays.create']);

test('first_collection does not let an update remove a game from every collection', function (array $payload) {
    $user = User::factory()->create();
    $collections = collect(['Casa', 'Viajes'])->map(
        fn ($name) => GameCollection::create(['created_by' => $user->id, 'name' => $name])
    );
    $game = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4]);
    $game->collections()->attach($collections->pluck('id'));

    $this->actingAs($user)
        ->put(route('games.collections.update', $game), $payload)
        ->assertSessionHasErrors('collection_ids');

    expect($game->collections()->pluck('game_collections.id')->sort()->values()->all())
        ->toBe($collections->pluck('id')->sort()->values()->all());
    $this->assertDatabaseCount('game_collections', 2);
})->with([
    'lista vacía' => [['first_collection' => true, 'collection_ids' => []]],
    'sin colecciones' => [['first_collection' => true]],
]);
