<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $user = User::factory()->create();

    $this->collection = GameCollection::create([
        'created_by' => $user->id,
        'name' => 'Colección de prueba',
    ]);

    // Configurar expresamente el usuario BGG para esta prueba.
    $this->collection->forceFill([
        'bgg_username' => 'tester_bgg',
    ])->save();

    $this->ownGame = Game::create([
        'name' => 'Juego propio',
        'bgg_id' => 1001,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->otherGame = Game::create([
        'name' => 'Juego ajeno',
        'bgg_id' => 2002,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->collection->games()->attach($this->ownGame->id);

    $this->expansion = $this->otherGame->expansions()->create([
        'name' => 'Expansión existente',
        'bgg_id' => 3003,
    ]);

    config(['services.bgg.token' => 'token-de-prueba']);

    // Impedir peticiones reales a BGG durante las pruebas.
    $this->bggThingXml = '<items></items>';
    Http::fake(fn () => Http::response($this->bggThingXml, 200));

    $this->ownedBggPreview = [
        'games' => [
            ['bgg_id' => 1001, 'name' => 'Juego propio'],
        ],
        'expansions' => [
            ['bgg_id' => 3003, 'name' => 'Expansión existente'],
        ],
    ];

    $this->mock(BggCollectionService::class, function ($mock) {
        $mock->shouldReceive('preview')
            ->once()
            ->with('tester_bgg')
            ->andReturnUsing(fn () => $this->ownedBggPreview);
    });
});

test('no asocia una expansión cuyo juego base no pertenece a la colección', function () {
    $resultado = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    $this->assertDatabaseMissing('game_collection_expansion', [
        'game_collection_id' => $this->collection->id,
        'expansion_id' => $this->expansion->id,
    ]);

    expect($resultado['pending'])->toHaveCount(1)
        ->and($resultado['pending'][0]['reason'])
        ->toBe('El juego base no pertenece a esta colección.');

    expect($this->expansion->fresh()->game_id)
        ->toBe($this->otherGame->id);
});

test('permite asociar una expansión existente cuando el juego base es propio', function () {
    $this->expansion->update([
        'game_id' => $this->ownGame->id,
    ]);

    $resultado = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    $this->assertDatabaseHas('game_collection_expansion', [
        'game_collection_id' => $this->collection->id,
        'expansion_id' => $this->expansion->id,
    ]);

    expect($resultado['existing'])->toHaveCount(1)
        ->and($resultado['pending'])->toBeEmpty()
        ->and($this->expansion->fresh()->name)
        ->toBe('Expansión existente');
});

test('reutiliza expansiones existentes sin consultar sus detalles BGG', function () {
    $this->expansion->update([
        'game_id' => $this->ownGame->id,
    ]);

    $result = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    expect($result['existing'])->toHaveCount(1)
        ->and($result['errors'])->toBeEmpty();

    Http::assertSentCount(0);

    $this->assertDatabaseHas('game_collection_expansion', [
        'game_collection_id' => $this->collection->id,
        'expansion_id' => $this->expansion->id,
    ]);
});

test('consulta solo la expansion nueva cuando hay existentes', function () {
    $this->expansion->update([
        'game_id' => $this->ownGame->id,
    ]);

    $this->ownedBggPreview['expansions'][] = [
        'bgg_id' => 4004,
        'name' => 'Expansión nueva',
    ];

    $this->bggThingXml =
        '<items><item id="4004"><name type="primary" value="Expansión nueva"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';

    $result = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    expect($result['existing'])->toHaveCount(1)
        ->and($result['imported'])->toHaveCount(1)
        ->and($result['errors'])->toBeEmpty();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['id'] === '4004');

    $this->assertDatabaseHas('expansions', [
        'bgg_id' => 4004,
        'game_id' => $this->ownGame->id,
    ]);
});

test('recupera las expansiones existentes con una sola consulta agrupada', function () {
    $this->expansion->update([
        'game_id' => $this->ownGame->id,
    ]);

    foreach (range(1, 7) as $number) {
        $expansion = $this->ownGame->expansions()->create([
            'name' => "Expansion $number",
            'bgg_id' => 5000 + $number,
        ]);

        $this->ownedBggPreview['expansions'][] = [
            'bgg_id' => $expansion->bgg_id,
            'name' => $expansion->name,
        ];
    }

    $db = DB::connection();

    $db->flushQueryLog();
    $db->enableQueryLog();

    try {
        $result = app(BggExpansionImporter::class)
            ->run($this->collection, true);

        $queries = collect($db->getQueryLog())
            ->filter(fn ($query) => preg_match(
                '/\bfrom\s+[`"]?expansions\b/i',
                $query['query']
            ))
            ->count();
    } finally {
        $db->disableQueryLog();
        $db->flushQueryLog();
    }

    expect($result['existing'])->toHaveCount(8)
        ->and($result['pending'])->toBeEmpty()
        ->and($result['errors'])->toBeEmpty()
        ->and($queries)->toBe(1);

    Http::assertSentCount(0);

    // La simulacion no modifica las colecciones.
    $this->assertDatabaseCount(
        'game_collection_expansion',
        0
    );
});
