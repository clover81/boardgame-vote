<?php

use App\Exceptions\BggServiceUnavailable;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección BGG',
        'bgg_username' => 'mi-usuario',
    ]);
    $this->details = [
        'bgg_id' => 100,
        'name' => 'Juego importado',
        'min_players' => 2,
        'max_players' => 4,
    ];
});

test('newly imported games save unique ideal player counts within their supported range', function () {
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('mi-usuario')->andReturn([
            'games' => [['bgg_id' => 100, 'name' => 'Juego', 'status' => 'new']],
        ]);
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(100)->andReturn([
            ...$this->details,
            'suggested_ideal_player_counts' => [1, 2, '2', 3, '4', 5, 0, -1],
        ]);

    $result = app(BggCollectionImporter::class)->importGames($this->collection);
    $game = Game::sole();

    expect($result['errors'])->toBe([])
        ->and($result['imported'])->toHaveCount(1)
        ->and($game->idealPlayerCounts()->orderBy('player_count')->pluck('player_count')->all())
        ->toBe([2, 3, 4])
        ->and($this->collection->games()->pluck('games.id')->all())->toBe([$game->id]);
});

test('games with invalid BGG player ranges are reported without creating a game', function ($min, $max) {
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(100)->andReturn([
            ...$this->details,
            'min_players' => $min,
            'max_players' => $max,
        ]);

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 1, [
        'games' => [['bgg_id' => 100, 'name' => 'Juego']],
    ]);

    expect($result['imported'])->toBe([])
        ->and($result['errors'])->toBe([[
            'bgg_id' => 100,
            'name' => 'Juego',
            'error' => 'BGG no ha devuelto un rango válido de jugadores.',
            'invalid_player_range' => true,
        ]])
        ->and($this->collection->games()->count())->toBe(0);
    $this->assertDatabaseCount('games', 0);
})->with([
    'missing minimum' => [null, 4],
    'missing maximum' => [2, null],
    'zero players' => [0, 0],
    'reversed range' => [4, 2],
    'maximum above MySQL capacity' => [2, 256],
    'both above MySQL capacity' => [256, 256],
]);

test('games without BGG suggestions import without ideal player counts', function ($suggestions) {
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('mi-usuario')->andReturn([
            'games' => [['bgg_id' => 100, 'name' => 'Juego', 'status' => 'new']],
        ]);
    $details = $this->details;
    if ($suggestions !== null) {
        $details['suggested_ideal_player_counts'] = $suggestions;
    }
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(100)->andReturn($details);

    $result = app(BggCollectionImporter::class)->importGames($this->collection);

    expect($result['errors'])->toBe([])
        ->and(Game::sole()->idealPlayerCounts()->count())->toBe(0);
})->with(['missing suggestions' => [null], 'empty suggestions' => [[]]]);

test('existing games keep their manually configured ideal counts even with an outdated preview', function ($status) {
    $game = Game::create([
        ...$this->details,
        'name' => 'Nombre propio',
        'game_mode' => 'competitive',
        'game_modes' => ['competitive'],
        'image_url' => 'https://example.com/portada-propia.jpg',
        'short_description' => 'Resumen escrito por mí',
        'full_description' => 'Descripción extensa personalizada',
        'description_source' => 'manual',
        'additional_information' => 'Notas personales',
        'bgg_url' => 'https://example.com/enlace-propio',
        'youtube_url' => 'https://example.com/tutorial-propio',
    ]);
    $ideal = $game->idealPlayerCounts()->create(['player_count' => 2]);
    $before = $game->fresh()->getAttributes();
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('mi-usuario')->andReturn([
            'games' => [['bgg_id' => 100, 'name' => 'Juego', 'status' => $status]],
        ]);
    // La base de datos local prevalece sobre una vista previa antigua.
    // Nunca volver a consultar ni sobrescribir un juego existente.
    $this->mock(BggService::class)->shouldNotReceive('game');

    $result = app(BggCollectionImporter::class)->importGames($this->collection);

    expect($result['errors'])->toBe([])
        ->and($game->fresh()->getAttributes())->toBe($before)
        ->and($game->idealPlayerCounts()->pluck('id')->all())->toBe([$ideal->id])
        ->and($game->idealPlayerCounts()->pluck('player_count')->all())->toBe([2])
        ->and($this->collection->games()->pluck('games.id')->all())->toBe([$game->id]);
})->with(['existing', 'new']);

test('reutiliza la consulta BGG en varios lotes sin repetir juegos', function () {
    $preview = [
        'games' => [
            ['bgg_id' => 100, 'name' => 'Juego A', 'status' => 'new'],
            ['bgg_id' => 101, 'name' => 'Juego B', 'status' => 'new'],
        ],
        'expansions' => [],
    ];

    // La vista previa ya está disponible: no se consulta otra vez.
    $this->mock(BggCollectionService::class)
        ->shouldNotReceive('preview');

    $bgg = $this->mock(BggService::class);

    foreach ([100, 101] as $id) {
        $bgg->shouldReceive('game')
            ->once()
            ->with($id)
            ->andReturn([
                'bgg_id' => $id,
                'name' => "Juego {$id}",
                'min_players' => 1,
                'max_players' => 4,
            ]);
    }

    $importer = app(BggCollectionImporter::class);

    $first = $importer->importGames($this->collection, 1, $preview);
    $second = $importer->importGames($this->collection, 1, $preview);
    $third = $importer->importGames($this->collection, 1, $preview);

    expect(array_column($first['imported'], 'bgg_id'))->toBe([100])
        ->and(array_column($second['imported'], 'bgg_id'))->toBe([101])
        ->and($third['imported'])->toBe([])
        ->and($first['remaining_before_import'])->toBe(2)
        ->and($second['remaining_before_import'])->toBe(1)
        ->and($third['remaining_before_import'])->toBe(0)
        ->and($first['errors'])->toBe([])
        ->and($second['errors'])->toBe([])
        ->and($third['errors'])->toBe([]);

    $this->assertDatabaseCount('games', 2);

    expect($this->collection->games()->count())->toBe(2);
});

test('collection import normalizes optional numeric data before saving', function ($min, $max, $weight, $expectedMin, $expectedMax, $expectedWeight) {
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(100)->andReturn([
            ...$this->details,
            'min_playtime' => $min,
            'max_playtime' => $max,
            'complexity' => $weight,
        ]);

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 1, [
        'games' => [['bgg_id' => 100, 'name' => 'Juego']],
    ]);

    $game = Game::sole();

    expect($result['errors'])->toBe([])
        ->and($result['imported'])->toHaveCount(1)
        ->and($game->min_playtime)->toBe($expectedMin)
        ->and($game->max_playtime)->toBe($expectedMax)
        ->and($game->complexity)->toBe($expectedWeight)
        ->and($this->collection->games()->count())->toBe(1);
})->with([
    'maximum outside storage range' => [30, 65536, 2.735, 30, null, '2.74'],
    'minimum outside storage range' => [65536, 60, 6.0, null, 60, null],
    'reversed range' => [90, 45, 0.0, null, null, null],
    'valid storage limits' => [1, 65535, 5.0, 1, 65535, '5.00'],
    'unknown duration and difficulty' => [null, null, null, null, null, null],
    'negative and zero duration' => [-1, 0, 0.5, null, null, null],
]);

test('imported ideal player counts respect catalog limits without lossy conversions', function (
    int $min,
    int $max,
    mixed $suggestions,
    array $expected
) {
    $this->mock(BggCollectionService::class)
        ->shouldNotReceive('preview');

    $this->mock(BggService::class)
        ->shouldReceive('game')
        ->once()
        ->with(100)
        ->andReturn([
            ...$this->details,
            'min_players' => $min,
            'max_players' => $max,
            'suggested_ideal_player_counts' => $suggestions,
        ]);

    $result = app(BggCollectionImporter::class)->importGames(
        $this->collection,
        1,
        ['games' => [
            ['bgg_id' => 100, 'name' => 'Juego'],
        ]]
    );

    $game = Game::sole();

    expect($result['errors'])->toBe([])
        ->and($result['imported'])->toHaveCount(1)
        ->and(
            $game->idealPlayerCounts()
                ->orderBy('player_count')
                ->pluck('player_count')
                ->all()
        )->toBe($expected)
        ->and($game->min_players)->toBe($min)
        ->and($game->max_players)->toBe($max);
})->with([
    'catalog upper limit' => [
        1, 25, [20, 21, 25, 255, '19', 20], [19, 20],
    ],
    'invalid numeric formats' => [
        1, 10, ['3+', '4.5', 5.5, true, false, '6abc', null, [], '2', 7],
        [2, 7],
    ],
    'outside supported range' => [
        3, 5, [1, 2, 3, '4', 5, 6, 0, -1],
        [3, 4, 5],
    ],
    'game above ideal catalog limit' => [
        21, 30, [20, 21, 25, 30],
        [],
    ],
    'malformed recommendations' => [
        1, 4, '3+', [],
    ],
    'duplicates and unordered values' => [
        1, 6, [6, 3, '3', 2, '6', 4],
        [2, 3, 4, 6],
    ],
]);

test('un error que afecta a todo BGG detiene el lote sin esperas inútiles', function (Throwable $error) {
    Sleep::fake();
    $this->mock(BggService::class)->shouldReceive('game')->once()->with(100)->andThrow($error);

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 20, [
        'games' => array_map(fn ($i) => ['bgg_id' => 99 + $i, 'name' => "Juego {$i}"], range(1, 20)),
    ]);

    expect($result['stopped'])->toBe('service')
        ->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0]['service'])->toBeTrue()
        ->and($result['remaining_before_import'])->toBe(20);
    Sleep::assertNeverSlept();
})->with([
    'HTTP 429' => fn () => new BggServiceUnavailable('BGG ha respondido con HTTP 429.'),
    'espera compartida activa' => fn () => new BggServiceUnavailable('BoardGameGeek está limitando las consultas (HTTP 429).'),
    'sin conexión' => fn () => new ConnectionException('cURL error 28'),
]);

test('un error de un juego concreto no detiene el resto del lote', function () {
    Sleep::fake();
    $this->mock(BggService::class)->shouldReceive('game')->twice()->andReturnUsing(
        fn (int $id) => $id === 100
            ? throw new RuntimeException('BGG no ha devuelto el juego solicitado.')
            : [...$this->details, 'bgg_id' => 101]
    );

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 20, [
        'games' => [['bgg_id' => 100, 'name' => 'Inexistente'], ['bgg_id' => 101, 'name' => 'Bueno']],
    ]);

    expect($result)->not->toHaveKey('stopped')
        ->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0])->not->toHaveKey('service')
        ->and($result['imported'])->toHaveCount(1);
    Sleep::assertSleptTimes(1);
});

test('con el servicio real, un 429 hace una sola petición aunque queden más juegos', function () {
    Sleep::fake();
    config(['services.bgg.token' => 'token-de-prueba']);
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '60'])]);

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 20, [
        'games' => array_map(fn ($i) => ['bgg_id' => 200 + $i, 'name' => "Juego {$i}"], range(1, 20)),
    ]);

    expect($result['stopped'])->toBe('service')
        ->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0]['error'])->toContain('HTTP 429');
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('no empieza un juego que podría no terminar antes del límite de tiempo', function () {
    Sleep::fake();
    $this->freezeTime();
    $this->mock(BggService::class)->shouldReceive('game')->once()->andReturn($this->details);

    // Hay tiempo para el primero (30 s), no para la pausa y el segundo.
    $result = app(BggCollectionImporter::class)->importGames($this->collection, 20, [
        'games' => [['bgg_id' => 100, 'name' => 'Primero'], ['bgg_id' => 101, 'name' => 'Segundo']],
    ], now()->getTimestamp() + BggCollectionImporter::SECONDS_PER_GAME + 2);

    expect($result['stopped'])->toBe('time')
        ->and($result['imported'])->toHaveCount(1)
        ->and($result['errors'])->toBe([]);
    Sleep::assertNeverSlept();
});

test('una ficha desactivada no se asocia, reactiva ni importa de nuevo', function () {
    $inactive = Game::create(['bgg_id' => 100, 'name' => 'Ficha retirada', 'min_players' => 1, 'max_players' => 4, 'is_active' => false]);
    $active = Game::create(['bgg_id' => 101, 'name' => 'Ficha activa', 'min_players' => 1, 'max_players' => 4, 'is_active' => true]);
    $this->mock(BggService::class)->shouldNotReceive('game');

    $result = app(BggCollectionImporter::class)->importGames($this->collection, 20, [
        'games' => [['bgg_id' => 100, 'name' => 'Ficha retirada'], ['bgg_id' => 101, 'name' => 'Ficha activa']],
    ]);

    expect(array_column($result['associated'], 'id'))->toBe([$active->id])
        ->and($result['inactive'])->toBe([[
            'id' => $inactive->id,
            'bgg_id' => 100,
            'name' => 'Ficha retirada',
            'reason' => 'La ficha está desactivada en la aplicación: no se ha añadido ni reactivado.',
        ]])
        ->and($result['remaining_before_import'])->toBe(0)
        ->and($this->collection->games()->pluck('games.id')->all())->toBe([$active->id])
        ->and($inactive->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseCount('games', 2);
});
