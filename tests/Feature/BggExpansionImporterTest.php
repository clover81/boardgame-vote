<?php

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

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

test('una expansion informativa que entra en una coleccion deja de serlo', function () {
    $this->expansion->update(['game_id' => $this->ownGame->id]);
    expect($this->expansion->fresh()->is_informational)->toBeTrue();

    app(BggExpansionImporter::class)->run($this->collection, false);

    expect($this->expansion->fresh()->is_informational)->toBeFalse();
});

test('una expansion importada nueva no es informativa', function () {
    $this->ownedBggPreview['expansions'] = [['bgg_id' => 4004, 'name' => 'Expansión nueva']];
    $this->bggThingXml =
        '<items><item id="4004"><name type="primary" value="Expansión nueva"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';

    app(BggExpansionImporter::class)->run($this->collection, false);

    expect(Expansion::query()->where('bgg_id', 4004)->value('is_informational'))->toBeFalse();
});

test('vincula una ficha manual sin perder sus datos y repetir la sincronización no la duplica', function () {
    $manual = $this->ownGame->expansions()->create([
        'name' => 'Preludio',
        'notes' => 'Primera edición',
        'image_url' => 'https://example.org/portada.jpg',
        'youtube_url' => 'https://youtube.com/watch?v=123',
    ]);
    $this->ownedBggPreview['expansions'] = [['bgg_id' => 4004, 'name' => 'Preludio']];
    $this->bggThingXml = '<items><item id="4004"><name type="primary" value="Preludio"/><image>https://example.org/otra.jpg</image><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';
    $importer = app(BggExpansionImporter::class);

    $preview = $importer->run($this->collection, true);
    expect($preview['ready'])->toHaveCount(1)
        ->and($manual->fresh()->bgg_id)->toBeNull()
        ->and($this->collection->expansions()->count())->toBe(0);

    $first = $importer->run($this->collection, false, $this->ownedBggPreview);
    $second = $importer->run($this->collection, false, $this->ownedBggPreview);

    expect($first['errors'])->toBe([])
        ->and($first['imported'])->toBe([])
        ->and(array_column($first['associated'], 'id'))->toBe([$manual->id])
        ->and($second['associated'])->toBe([])
        ->and($this->collection->expansions()->sole()->id)->toBe($manual->id)
        ->and($this->ownGame->expansions()->count())->toBe(1);

    $manual->refresh();
    expect((int) $manual->bgg_id)->toBe(4004)
        ->and($manual->is_informational)->toBeFalse()
        ->and($manual->notes)->toBe('Primera edición')
        ->and($manual->image_url)->toBe('https://example.org/portada.jpg')
        ->and($manual->youtube_url)->toBe('https://youtube.com/watch?v=123')
        ->and($manual->bgg_url)->toBe('https://boardgamegeek.com/boardgameexpansion/4004');
});

test('una coincidencia dudosa queda pendiente y las demás expansiones se importan', function (string $case) {
    $manual = $this->ownGame->expansions()->create([
        'name' => 'Preludio',
        'bgg_id' => $case === 'otro id' ? 8888 : null,
        'bgg_url' => $case === 'otro enlace' ? 'https://boardgamegeek.com/boardgameexpansion/8888' : null,
        'is_active' => $case !== 'inactiva',
    ]);
    if ($case === 'compartida') {
        $other = GameCollection::create(['created_by' => User::factory()->create()->id, 'name' => 'Otra colección']);
        $other->games()->attach($this->ownGame->id);
    }
    $original = $manual->fresh()->getAttributes();
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Preludio'],
        ['bgg_id' => 4005, 'name' => 'Venus'],
    ];
    $this->bggThingXml = '<items>
        <item id="4004"><name type="primary" value="Preludio"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
        <item id="4005"><name type="primary" value="Venus"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
    </items>';
    $importer = app(BggExpansionImporter::class);
    $preview = $importer->run($this->collection, true);
    $result = $importer->run($this->collection, false, $this->ownedBggPreview);

    expect(array_column($preview['pending'], 'bgg_id'))->toBe([4004])
        ->and($result['pending'])->toBe($preview['pending'])
        ->and($result['errors'])->toBe([])
        ->and(array_column($result['imported'], 'bgg_id'))->toBe([4005])
        ->and($manual->fresh()->getAttributes())->toBe($original)
        ->and((int) $this->collection->expansions()->sole()->bgg_id)->toBe(4005);
})->with(['otro id', 'otro enlace', 'inactiva', 'compartida']);

test('dos identificadores de BGG con el mismo título no se asignan por orden de llegada', function () {
    $manual = $this->ownGame->expansions()->create(['name' => 'Preludio']);
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Preludio'],
        ['bgg_id' => 4005, 'name' => 'Preludio'],
    ];
    $this->bggThingXml = '<items>
        <item id="4004"><name type="primary" value="Preludio"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
        <item id="4005"><name type="primary" value="Preludio"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
    </items>';
    $result = app(BggExpansionImporter::class)->run($this->collection, false);

    expect($result['errors'])->toBe([])
        ->and($result['pending'])->toHaveCount(2)
        ->and($manual->fresh()->bgg_id)->toBeNull()
        ->and($this->collection->expansions()->count())->toBe(0);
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

test('una expansion creada durante la importacion se comprueba antes de asociarla', function (bool $sameBase) {
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Expansión BGG'],
    ];

    $this->bggThingXml = <<<'XML'
<items>
    <item type="boardgameexpansion" id="4004">
        <name type="primary" value="Expansión BGG"/>
        <link type="boardgameexpansion" id="1001" inbound="true"/>
    </item>
</items>
XML;

    $base = $sameBase ? $this->ownGame : $this->otherGame;
    $inserted = false;

    // Simular que la expansión aparece justo después
    // de la consulta que comprobaba si ya existía.
    DB::listen(function ($query) use ($base, &$inserted) {
        if (
            $inserted
            || ! str_starts_with(strtolower($query->sql), 'select')
            || ! str_contains($query->sql, 'expansions')
            || ! preg_match('/\bbgg_id[`"]?\s*=\s*\?/i', $query->sql)
            || ! in_array(4004, $query->bindings, true)
        ) {
            return;
        }

        $inserted = true;

        $base->expansions()->create([
            'name' => 'Expansión creada por otro proceso',
            'bgg_id' => 4004,
        ]);
    });

    $result = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    expect($inserted)->toBeTrue();

    $expansion = Expansion::query()
        ->where('bgg_id', 4004)
        ->sole();

    expect($expansion->game_id)->toBe($base->id)
        ->and($expansion->name)
        ->toBe('Expansión creada por otro proceso')
        ->and($result['imported'])->toBe([])
        ->and($result['errors'])->toBe([]);

    if ($sameBase) {
        expect($result['associated'])->toHaveCount(1)
            ->and($result['existing'])->toHaveCount(1)
            ->and($result['pending'])->toBe([]);

        expect($result['associated'][0]['game_id'])
            ->toBe($base->id);

        $this->assertDatabaseHas('game_collection_expansion', [
            'game_collection_id' => $this->collection->id,
            'expansion_id' => $expansion->id,
        ]);
    } else {
        expect($result['associated'])->toBe([])
            ->and($result['existing'])->toBe([])
            ->and($result['pending'])->toHaveCount(1);

        $this->assertDatabaseMissing('game_collection_expansion', [
            'game_collection_id' => $this->collection->id,
            'expansion_id' => $expansion->id,
        ]);
    }
})->with([
    'mismo juego base' => true,
    'juego base diferente' => false,
]);

test('un fallo al asociar una expansion revierte su creacion', function () {
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Expansión BGG'],
    ];

    $this->bggThingXml = <<<'XML'
<items>
    <item type="boardgameexpansion" id="4004">
        <name type="primary" value="Expansión BGG"/>
        <link type="boardgameexpansion" id="1001" inbound="true"/>
    </item>
</items>
XML;

    $failed = false;

    DB::listen(function ($query) use (&$failed) {
        if (
            ! $failed
            && str_starts_with(strtolower($query->sql), 'insert')
            && str_contains($query->sql, 'game_collection_expansion')
        ) {
            $failed = true;

            throw new RuntimeException('Fallo de asociación simulado.');
        }
    });

    $result = app(BggExpansionImporter::class)
        ->run($this->collection, false);

    expect($failed)->toBeTrue()
        ->and($result['imported'])->toBe([])
        ->and($result['errors'])->toHaveCount(1);

    $this->assertDatabaseMissing('expansions', [
        'bgg_id' => 4004,
    ]);

    $this->assertDatabaseCount('game_collection_expansion', 0);
});

test('revalida una expansion existente si sus datos cambian tras la consulta agrupada', function (string $change) {
    $this->expansion->update(['game_id' => $this->ownGame->id]);
    $changed = false;

    DB::listen(function ($query) use ($change, &$changed) {
        if (
            $changed
            || ! str_starts_with(strtolower($query->sql), 'select')
            || ! preg_match('/\bfrom\s+[`"]?expansions\b/i', $query->sql)
        ) {
            return;
        }

        $changed = true;

        match ($change) {
            'membership' => $this->collection->games()->detach($this->ownGame->id),
            'inactive base' => $this->ownGame->update(['is_active' => false]),
            'inactive expansion' => $this->expansion->update(['is_active' => false]),
            'base link' => $this->ownGame->update(['bgg_id' => 9001]),
            'expansion link' => $this->expansion->update(['bgg_id' => 9002]),
            'parent' => $this->expansion->update(['game_id' => $this->otherGame->id]),
        };
    });

    $result = app(BggExpansionImporter::class)->run($this->collection, false);

    expect($changed)->toBeTrue()
        ->and($result['pending'])->toHaveCount(1)
        ->and($result['existing'])->toBe([])
        ->and($result['associated'])->toBe([])
        ->and($result['errors'])->toBe([]);

    $this->assertDatabaseCount('game_collection_expansion', 0);
    Http::assertSentCount(0);
})->with(['membership', 'base link', 'expansion link', 'parent', 'inactive base', 'inactive expansion']);

test('una expansion nueva queda pendiente si cambia su juego base durante la consulta', function (array $update) {
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Expansión BGG'],
    ];

    $this->bggThingXml = '<items><item id="4004"><name type="primary" value="Expansión BGG"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';
    $changed = false;

    DB::listen(function ($query) use (&$changed, $update) {
        if (
            ! $changed
            && str_starts_with(strtolower($query->sql), 'select')
            && preg_match('/\bfrom\s+[`"]?expansions\b/i', $query->sql)
        ) {
            $changed = true;
            $this->ownGame->update($update);
        }
    });

    $result = app(BggExpansionImporter::class)->run($this->collection, false);

    expect($changed)->toBeTrue()
        ->and($result['pending'])->toHaveCount(1)
        ->and($result['imported'])->toBe([])
        ->and($result['errors'])->toBe([]);

    $this->assertDatabaseMissing('expansions', ['bgg_id' => 4004]);
    $this->assertDatabaseCount('game_collection_expansion', 0);
})->with([
    'cambio de identificador' => [['bgg_id' => 9001]],
    'desactivación' => [['is_active' => false]],
]);

test('una base inactiva deja las expansiones pendientes y conserva las asociaciones anteriores', function (bool $dryRun) {
    $this->ownGame->update(['is_active' => false]);
    $this->expansion->update(['game_id' => $this->ownGame->id]);
    $kept = $this->ownGame->expansions()->create(['bgg_id' => 3004, 'name' => 'Conservada']);
    $this->collection->expansions()->attach($kept->id);
    $this->ownedBggPreview['expansions'][] = ['bgg_id' => 3004, 'name' => 'Conservada'];
    $this->ownedBggPreview['expansions'][] = ['bgg_id' => 4004, 'name' => 'Nueva'];
    $this->bggThingXml = '<items><item id="4004"><name type="primary" value="Nueva"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';

    $result = app(BggExpansionImporter::class)->run($this->collection, $dryRun);

    expect(array_column($result['pending'], 'bgg_id'))->toBe([3003, 3004, 4004])
        ->and($result['ready'])->toBe([])
        ->and($result['associated'])->toBe([])
        ->and($result['imported'])->toBe([])
        ->and($result['errors'])->toBe([])
        ->and($this->collection->expansions()->sole()->id)->toBe($kept->id)
        ->and($this->ownGame->fresh()->is_active)->toBeFalse()
        ->and($this->expansion->fresh()->is_informational)->toBeTrue();
    foreach ($result['pending'] as $entry) {
        expect($entry['reason'])->toContain('juego base está desactivado');
    }
    $this->assertDatabaseMissing('expansions', ['bgg_id' => 4004]);
})->with([true, false]);

test('elige la única base activa y permite reanudar al reactivar otra base', function () {
    $this->ownGame->update(['is_active' => false]);
    $this->collection->games()->attach($this->otherGame->id);
    $this->ownedBggPreview['games'][] = ['bgg_id' => 2002, 'name' => 'Otra base'];
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 4004, 'name' => 'Compatible con ambas'],
        ['bgg_id' => 4005, 'name' => 'Solo primera base'],
    ];
    $this->bggThingXml = '<items>
        <item id="4004"><link type="boardgameexpansion" id="1001" inbound="true"/><link type="boardgameexpansion" id="2002" inbound="true"/></item>
        <item id="4005"><link type="boardgameexpansion" id="1001" inbound="true"/></item>
    </items>';
    $importer = app(BggExpansionImporter::class);
    $first = $importer->run($this->collection, false);
    expect(array_column($first['pending'], 'bgg_id'))->toBe([4005])
        ->and(array_column($first['imported'], 'game_id'))->toBe([$this->otherGame->id]);

    $this->ownGame->update(['is_active' => true]);
    $second = $importer->run($this->collection, false, $this->ownedBggPreview);
    expect($second['pending'])->toBe([])
        ->and($second['errors'])->toBe([])
        ->and(array_column($second['imported'], 'game_id'))->toBe([$this->ownGame->id])
        ->and($this->collection->expansions()->count())->toBe(2);
});

test('una expansión desactivada queda pendiente sin asociarse ni reactivarse', function () {
    $mine = $this->ownGame->expansions()->create(['name' => 'Expansión retirada', 'bgg_id' => 3004, 'is_active' => false]);

    $this->ownedBggPreview = [
        'games' => [['bgg_id' => 1001, 'name' => 'Juego propio']],
        'expansions' => [['bgg_id' => 3004, 'name' => 'Expansión retirada']],
    ];

    $result = app(BggExpansionImporter::class)->run($this->collection, false);

    expect($result['pending'])->toBe([[
        'bgg_id' => 3004,
        'name' => 'Expansión retirada',
        'reason' => 'La ficha de la expansión está desactivada en la aplicación: no se ha asociado ni reactivado.',
    ]])
        ->and($this->collection->expansions()->count())->toBe(0)
        ->and($mine->fresh()->is_active)->toBeFalse();
});

test('las expansiones nuevas se comprueban con una consulta agrupada, no una por expansión', function () {
    // 15 expansiones nuevas cuyo juego base no es de la colección: quedan
    // pendientes sin escribir nada, así solo cuentan las lecturas.
    $this->ownedBggPreview['expansions'] = array_map(
        fn ($i) => ['bgg_id' => 5000 + $i, 'name' => "Nueva {$i}"],
        range(1, 15)
    );
    $this->bggThingXml = '<items>'.implode('', array_map(
        fn ($i) => '<item id="'.(5000 + $i).'"><name type="primary" value="Nueva '.$i.'"/><link type="boardgameexpansion" id="2002" inbound="true"/></item>',
        range(1, 15)
    )).'</items>';

    DB::enableQueryLog();
    $result = app(BggExpansionImporter::class)->run($this->collection, true);
    $reads = collect(DB::getQueryLog())
        ->filter(fn (array $q) => preg_match('/\bfrom\s+[`"]?expansions\b/i', $q['query']) === 1)
        ->count();
    DB::disableQueryLog();

    expect($result['pending'])->toHaveCount(15)
        ->and($reads)->toBe(2);
});

test('una expansión creada por otra sincronización mientras se consultaba BGG se reutiliza', function () {
    $this->ownedBggPreview['expansions'] = [['bgg_id' => 4004, 'name' => 'Expansión nueva']];

    // Mientras llega la respuesta de BGG, otra importación crea la ficha.
    Http::fake(function () {
        $this->concurrent = $this->ownGame->expansions()->create(['bgg_id' => 4004, 'name' => 'Creada por otra sincronización']);

        return Http::response('<items><item id="4004"><name type="primary" value="Expansión nueva"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>', 200);
    });

    $result = app(BggExpansionImporter::class)->run($this->collection, false);

    expect(Expansion::query()->where('bgg_id', 4004)->count())->toBe(1)
        ->and($result['imported'])->toBe([])
        ->and($this->collection->expansions()->pluck('expansions.id')->all())->toBe([$this->concurrent->id]);
});

test('no empieza una consulta de detalles que podría no terminar antes de la hora límite', function () {
    Sleep::fake();
    $this->freezeTime();
    // 25 expansiones nuevas: dos consultas de 20 y 5.
    $this->ownedBggPreview['expansions'] = array_map(fn ($i) => ['bgg_id' => 6000 + $i, 'name' => "Nueva {$i}"], range(1, 25));

    $result = app(BggExpansionImporter::class)->run(
        $this->collection,
        true,
        null,
        now()->getTimestamp() + BggExpansionImporter::SECONDS_PER_REQUEST + 2
    );

    $unchecked = array_values(array_filter($result['pending'], fn ($p) => str_contains($p['reason'], 'No ha dado tiempo')));
    expect($result['stopped'])->toBe('time')
        ->and($result['unchecked'])->toBe(5)
        ->and(array_column($unchecked, 'bgg_id'))->toBe(range(6021, 6025));
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('al vencer el plazo durante una escritura guarda la primera expansión y reanuda sin duplicados', function () {
    $this->freezeTime();
    $this->ownedBggPreview['expansions'] = [
        ['bgg_id' => 6001, 'name' => 'Primera'],
        ['bgg_id' => 6002, 'name' => 'Segunda'],
    ];
    $this->bggThingXml = '<items>
        <item id="6001"><name type="primary" value="Primera"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
        <item id="6002"><name type="primary" value="Segunda"/><link type="boardgameexpansion" id="1001" inbound="true"/></item>
    </items>';
    Expansion::created(function (Expansion $expansion) {
        if ((int) $expansion->bgg_id === 6001) {
            $this->travel(100)->seconds();
        }
    });

    $importer = app(BggExpansionImporter::class);
    $first = $importer->run($this->collection, false, null, now()->getTimestamp() + 100);

    expect($first['stopped'])->toBe('time')
        ->and($first['unchecked'])->toBe(1)
        ->and(array_column($first['imported'], 'bgg_id'))->toBe([6001])
        ->and(array_column($first['pending'], 'bgg_id'))->toBe([6002])
        ->and(Expansion::where('bgg_id', 6002)->exists())->toBeFalse();

    $second = $importer->run($this->collection, false, $this->ownedBggPreview, now()->getTimestamp() + 100);

    expect(array_column($second['imported'], 'bgg_id'))->toBe([6002])
        ->and($second['pending'])->toBe([])
        ->and($second['errors'])->toBe([])
        ->and($this->collection->expansions()->count())->toBe(2);
});

test('la sincronización reconoce ambos enlaces oficiales sin sustituir el enlace manual', function ($url) {
    $manual = $this->ownGame->expansions()->create([
        'name' => 'Preludio',
        'bgg_url' => $url,
        'notes' => 'Primera edición',
    ]);
    $this->ownedBggPreview['expansions'] = [['bgg_id' => 4004, 'name' => 'Preludio']];
    $this->bggThingXml = '<items><item id="4004"><name type="primary" value="Preludio"/><link type="boardgameexpansion" id="1001" inbound="true"/></item></items>';

    $result = app(BggExpansionImporter::class)->run($this->collection, false, $this->ownedBggPreview);
    expect($result['pending'])->toBe([])
        ->and($manual->refresh()->bgg_id)->toBe(4004)
        ->and($manual->bgg_url)->toBe($url)
        ->and($manual->notes)->toBe('Primera edición')
        ->and($this->collection->expansions()->sole()->id)->toBe($manual->id);
})->with([
    'https://boardgamegeek.com/boardgame/4004/preludio',
    'https://www.boardgamegeek.com/boardgameexpansion/4004?ref=me',
]);
