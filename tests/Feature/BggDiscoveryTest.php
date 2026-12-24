<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggDiscoveryIndex;
use App\Services\BggService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->friend = User::factory()->create();
    config(['auth.catalog_admin_user_id' => $this->owner->id, 'services.bgg.token' => 'test-token', 'services.bgg.base_url' => 'https://boardgamegeek.com/xmlapi2']);

    $this->makeDiscovery = function (int $id, array $attributes = [], ?array $vote = null) {
        DB::table('bgg_discovery_games')->insert([
            'bgg_id' => $id,
            'name' => 'Game '.$id,
            'min_players' => 3,
            'max_players' => 8,
            'rank' => $id,
            'rating' => 7.5,
            'max_playtime' => 60,
            'details_at' => now(),
            ...$attributes,
        ]);
        if ($vote !== null) {
            DB::table('bgg_discovery_votes')->insert([
                'bgg_id' => $id,
                'players' => 7,
                'best_votes' => $vote[0],
                'recommended_votes' => $vote[1],
                'not_recommended_votes' => $vote[2],
            ]);
        }
    };
});

test('solo el administrador accede al explorador y a sus operaciones', function () {
    Http::fake();
    $this->getJson('/discover')->assertUnauthorized();
    $this->actingAs($this->friend)->get('/discover')->assertForbidden();
    $this->getJson('/discover/search?q=Azul')->assertForbidden();
    $this->postJson('/discover/index')->assertForbidden();
    $this->postJson('/discover/games', ['bgg_id' => 42])->assertForbidden();
    $this->putJson('/discover/purchases/42', ['priority' => 1])->assertForbidden();
    $this->deleteJson('/discover/purchases/42')->assertForbidden();
    Http::assertNothingSent();

    $this->actingAs($this->owner)->get('/discover')
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('discovery/index')->where('can_discover_games', true)->where('games.total', 0));
});

test('los filtros distinguen óptimo recomendado admitido y muestras escasas', function () {
    ($this->makeDiscovery)(11, [], [60, 30, 10]);
    ($this->makeDiscovery)(12, [], [15, 70, 5]);
    ($this->makeDiscovery)(13, [], [3, 0, 0]);
    ($this->makeDiscovery)(14, [], [1, 2, 40]);
    ($this->makeDiscovery)(15, ['max_players' => 6], [60, 10, 0]);
    ($this->makeDiscovery)(16);
    ($this->makeDiscovery)(17, ['min_players' => null, 'max_players' => null, 'details_at' => null]);

    $this->actingAs($this->owner)->get('/discover')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 1)->where('games.data.0.bgg_id', 11));
    $this->get('/discover?fit=recommended')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 2));
    $this->get('/discover?min_votes=0')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 2));
    $this->get('/discover?fit=allowed')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 5));
    $this->get('/discover?players=0')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 7));
    $this->get('/discover?duration=30')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 0));
});

test('excluir juegos propios no excluye los juegos exclusivos de otros usuarios', function () {
    ($this->makeDiscovery)(100, [], [60, 20, 10]);
    ($this->makeDiscovery)(200, [], [60, 20, 10]);
    $own = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Propia']);
    $foreign = GameCollection::forceCreate(['created_by' => $this->friend->id, 'name' => 'Ajena']);
    foreach ([$own, $foreign] as $i => $collection) {
        $collection->games()->attach(Game::create(['name' => 'Game '.($i + 1), 'bgg_id' => ($i + 1) * 100, 'min_players' => 3, 'max_players' => 8]));
    }

    $this->actingAs($this->owner)->get('/discover')->assertInertia(fn (Assert $page) => $page
        ->where('games.total', 1)->where('games.data.0.bgg_id', 200));
    $this->get('/discover?exclude_owned=0')->assertInertia(fn (Assert $page) => $page->where('games.total', 2)->where('games.data.0.owned', 1));
});

test('futuras compras no crea ni modifica fichas en la ludoteca y es privada por cuenta', function () {
    ($this->makeDiscovery)(42, [], [60, 30, 10]);
    $this->actingAs($this->owner);
    $this->put('/discover/purchases/42', ['priority' => 1, 'target_price' => 55.50, 'notes' => 'Para 7', 'user_id' => $this->friend->id])->assertRedirect();
    $this->put('/discover/purchases/42', ['priority' => 2, 'target_price' => 50, 'notes' => 'Esperar'])->assertRedirect();
    $this->assertDatabaseCount('bgg_purchase_candidates', 1);
    $this->assertDatabaseHas('bgg_purchase_candidates', ['user_id' => $this->owner->id, 'bgg_id' => 42, 'priority' => 2, 'notes' => 'Esperar']);
    expect(Game::count())->toBe(0);
    $this->get('/discover?tab=saved')->assertInertia(fn (Assert $page) => $page->where('games.total', 1));
    $this->actingAs($this->friend)->delete('/discover/purchases/42')->assertForbidden();
    $this->assertDatabaseCount('bgg_purchase_candidates', 1);
    $this->actingAs($this->owner)->delete('/discover/purchases/42')->assertRedirect();
    $this->assertDatabaseCount('bgg_purchase_candidates', 0);
});

test('importar CSV solo registra el rango inicial, sin borrar datos ni compras', function () {
    $csv = "id,name,yearpublished,rank,average,usersrated,is_expansion\n123,Game one,2020,2,7.9,500,0\n456,Outside,2020,5001,8,1,0\n789,Expansion,2020,1,8,1,1\n";
    $this->actingAs($this->owner)->post('/discover/index', ['catalogue' => UploadedFile::fake()->createWithContent('boardgames_ranks.csv', $csv)])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('bgg_discovery_games', 1);
    $this->assertDatabaseHas('bgg_discovery_games', ['bgg_id' => 123, 'rank' => 2, 'details_at' => null]);
    $this->put('/discover/purchases/123', ['priority' => 1])->assertRedirect();
    $this->post('/discover/index', ['catalogue' => UploadedFile::fake()->createWithContent('boardgames_ranks.csv', $csv)])->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/discover/index', ['catalogue' => UploadedFile::fake()->createWithContent('bad.csv', 'id,name')])->assertSessionHasErrors('catalogue');
    $this->assertDatabaseCount('bgg_discovery_games', 1);
    $this->assertDatabaseCount('bgg_purchase_candidates', 1);
    expect(Game::count())->toBe(0);
});

test('actualizar por lotes conserva votos exactos, descarta 7+ y no reemplaza juegos locales', function () {
    ($this->makeDiscovery)(123, ['details_at' => null]);
    ($this->makeDiscovery)(124, ['details_at' => null]);
    Http::fake(['boardgamegeek.com/*' => Http::response(<<<'XML'
<items>
    <item type="boardgame" id="123">
        <name type="primary" value="Game one"/>
        <yearpublished value="2024"/>
        <minplayers value="3"/><maxplayers value="8"/>
        <minplaytime value="30"/><maxplaytime value="60"/>
        <poll name="suggested_numplayers">
            <results numplayers="7"><result value="Best" numvotes="40"/><result value="Recommended" numvotes="10"/><result value="Not Recommended" numvotes="5"/></results>
            <results numplayers="7+"><result value="Best" numvotes="500"/></results>
        </poll>
        <statistics><ratings><average value="7.5"/><usersrated value="500"/><averageweight value="2.25"/><ranks><rank name="boardgame" value="100"/></ranks></ratings></statistics>
        <link type="boardgamecategory" value="Economic"/>
    </item>
</items>
XML, 200)]);
    expect(app(BggDiscoveryIndex::class)->refresh(app(BggService::class)))->toBe(1);
    Http::assertSentCount(1);
    $this->assertDatabaseHas('bgg_discovery_votes', ['bgg_id' => 123, 'players' => 7, 'best_votes' => 40]);
    $this->assertDatabaseCount('bgg_discovery_votes', 1);
    $this->assertDatabaseHas('bgg_discovery_games', ['bgg_id' => 124, 'details_at' => null]);
    expect(DB::table('bgg_discovery_games')->where('bgg_id', 124)->value('refresh_after'))->not->toBeNull();
    expect(Game::count())->toBe(0);
});

test('solo detecta como prestables los juegos activos de colecciones públicas', function () {
    foreach ([101, 102, 103] as $id) {
        ($this->makeDiscovery)($id, [], [50, 20, 10]);
    }

    $public = GameCollection::forceCreate(['created_by' => $this->friend->id, 'name' => 'Pública', 'is_public' => true]);
    $private = GameCollection::forceCreate(['created_by' => $this->friend->id, 'name' => 'Privada', 'is_public' => false]);
    foreach ([$public, $private, $public] as $i => $collection) {
        $collection->games()->attach(Game::create([
            'name' => 'Game '.($i + 101), 'bgg_id' => $i + 101,
            'min_players' => 3, 'max_players' => 8, 'is_active' => $i !== 2,
        ]));
    }

    $this->actingAs($this->owner)->get('/discover?exclude_shared=1')
        ->assertInertia(fn (Assert $page) => $page->where('games.total', 2)->where('games.data.0.bgg_id', 102));
    $this->get('/discover?exclude_shared=0')
        ->assertInertia(fn (Assert $page) => $page->where('games.data.0.shared', 1)->where('games.data.1.shared', null));
});

test('la cobertura cuenta juegos distintos activos, ideales válidos y partidas propias', function () {
    $own = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Propia']);
    $second = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Otra']);
    $foreign = GameCollection::forceCreate(['created_by' => $this->friend->id, 'name' => 'Ajena', 'is_public' => true]);
    $game = Game::create(['name' => 'Seven', 'min_players' => 4, 'max_players' => 7, 'is_active' => true]);
    $game->idealPlayerCounts()->create(['player_count' => 7]);
    $own->games()->attach($game);
    $second->games()->attach($game);
    $foreign->games()->attach(Game::create(['name' => 'Foreign', 'min_players' => 4, 'max_players' => 8, 'is_active' => true]));
    $own->games()->attach(Game::create(['name' => 'Archived', 'min_players' => 4, 'max_players' => 8, 'is_active' => false]));

    $this->actingAs($this->owner)->get('/discover')
        ->assertInertia(fn (Assert $page) => $page
            ->where('coverage.5.players', 7)->where('coverage.5.allowed', 1)->where('coverage.5.ideal', 1)
            ->where('coverage.6.players', 8)->where('coverage.6.allowed', 0));
});

test('un ZIP oficial se lee sin extraer archivos y se valida cada entrada', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('La extensión ZIP no está disponible.');
    }

    $path = tempnam(sys_get_temp_dir(), 'bgg-zip-');
    try {
        $zip = new ZipArchive;
        expect($zip->open($path, ZipArchive::OVERWRITE))->toBeTrue();
        $zip->addFromString('boardgames_ranks.csv', "id,name,yearpublished,rank,average,usersrated\n123,Game one,2020,2,7.9,500\n");
        $zip->close();
        expect(app(BggDiscoveryIndex::class)->import($path, 'zip'))->toBe(1);
        $this->assertDatabaseHas('bgg_discovery_games', ['bgg_id' => 123]);
    } finally {
        unlink($path);
    }
});

test('guardar y quitar conserva la pestaña y no permite URL de retorno externa', function () {
    ($this->makeDiscovery)(42, [], [60, 30, 10]);
    $this->actingAs($this->owner)
        ->put('/discover/purchases/42', ['priority' => 1, 'return_to' => '/discover?tab=saved&players=7'])
        ->assertRedirect(route('discovery.index', ['tab' => 'saved', 'players' => '7']));
    $this->delete('/discover/purchases/42', ['return_to' => 'https://example.com'])
        ->assertRedirect(route('discovery.index'));
    $this->assertDatabaseCount('bgg_purchase_candidates', 0);
});

test('la cola respeta el bloqueo global de BGG y reintenta sin borrar el índice', function () {
    ($this->makeDiscovery)(123, ['details_at' => null]);
    Http::fake(['boardgamegeek.com/*' => Http::response('', 429)]);
    $this->artisan('bgg:refresh-discovery')->assertSuccessful();
    $this->artisan('bgg:refresh-discovery')->assertSuccessful();
    Http::assertSentCount(1);
    $this->assertDatabaseHas('bgg_discovery_games', ['bgg_id' => 123, 'details_at' => null]);
});

test('reimportar el índice quita el puesto a quien sale del ranking y conserva su ficha', function () {
    $index = app(BggDiscoveryIndex::class);
    $import = function (string $rows) use ($index) {
        $path = tempnam(sys_get_temp_dir(), 'bgg-csv-');
        file_put_contents($path, "id,name,yearpublished,rank,average,usersrated\n".$rows);
        try {
            return $index->import($path, 'csv');
        } finally {
            unlink($path);
        }
    };

    $import("1,Azul,2017,1,7.8,100\n2,Dixit,2008,2,7.3,100\n");
    DB::table('bgg_purchase_candidates')->insert(['user_id' => $this->owner->id, 'bgg_id' => 2, 'priority' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $import("3,Cascadia,2021,1,7.9,100\n1,Azul,2017,2,7.8,100\n");

    expect(DB::table('bgg_discovery_games')->orderBy('bgg_id')->pluck('rank', 'bgg_id')->all())
        ->toBe([1 => 2, 2 => null, 3 => 1])
        ->and(DB::table('bgg_purchase_candidates')->where('bgg_id', 2)->exists())->toBeTrue();
});

test('si la subida falla en el servidor se explica el límite', function () {
    $file = new UploadedFile(UploadedFile::fake()->create('boardgames_ranks.zip', 10)->getPathname(), 'boardgames_ranks.zip', null, UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($this->owner)->post('/discover/index', ['catalogue' => $file])
        ->assertSessionHasErrors(['catalogue' => 'El archivo no se ha podido subir: puede que supere el límite del servidor ('
            .ini_get('upload_max_filesize').'). Prueba con el ZIP oficial, que ocupa menos que el CSV.']);
});
