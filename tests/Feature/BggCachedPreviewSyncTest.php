<?php

use App\Jobs\SyncBggCollection;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección de prueba',
        'bgg_username' => 'usuario_bgg',
        'bgg_sync_status' => 'pending',
    ]);

    $this->preview = [
        'summary' => [
            'games' => 1, 'games_existing' => 0, 'games_new' => 1,
            'expansions' => 1, 'expansions_existing' => 0, 'expansions_new' => 1,
        ],
        'games' => [['bgg_id' => 1001, 'name' => 'Juego', 'status' => 'new']],
        'expansions' => [['bgg_id' => 2001, 'name' => 'Expansión', 'status' => 'new']],
    ];
});

test('la sincronización reutiliza una vista previa reciente y no prolonga su caché', function () {
    $key = $this->collection->bggPreviewCacheKey();
    Cache::put($key, $this->preview, now()->addMinutes(5));
    $this->travel(4)->minutes();

    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')
        ->once()->with(Mockery::type(GameCollection::class), 20, $this->preview, Mockery::type('int'))
        ->andReturn(['imported' => [['bgg_id' => 1001]], 'errors' => [], 'remaining_before_import' => 1]);
    $this->mock(BggExpansionImporter::class)->shouldReceive('run')
        ->once()->with(Mockery::type(GameCollection::class), false, $this->preview, Mockery::type('int'))
        ->andReturn(['imported' => [['bgg_id' => 2001]], 'pending' => [], 'errors' => []]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    expect($this->collection->fresh()->bgg_sync_status)->toBe('completed')
        ->and($this->collection->fresh()->bgg_sync_games_added)->toBe(1)
        ->and($this->collection->fresh()->bgg_sync_expansions_added)->toBe(1)
        ->and(Cache::has($key))->toBeFalse();

    $this->travelBack();
});

test('la sincronización consulta BGG si no tiene una vista previa válida propia', function (string $scenario) {
    $oldKey = $this->collection->bggPreviewCacheKey();

    if ($scenario === 'expired') {
        Cache::put($oldKey, $this->preview, now()->addMinutes(5));
        $this->travel(5)->minutes();
        expect(Cache::has($oldKey))->toBeFalse();
    } elseif ($scenario === 'changed_username') {
        Cache::put($oldKey, $this->preview, now()->addMinutes(5));
        $this->collection->forceFill(['bgg_username' => 'otra_cuenta'])->save();
        expect($this->collection->bggPreviewCacheKey())->not->toBe($oldKey);
    } elseif ($scenario === 'other_collection') {
        $other = GameCollection::forceCreate([
            'created_by' => User::factory()->create()->id,
            'name' => 'Otra colección',
            'bgg_username' => $this->collection->bgg_username,
        ]);
        Cache::put($other->bggPreviewCacheKey(), $this->preview, now()->addMinutes(5));
    }

    $fresh = [
        'summary' => [
            'games' => 0, 'games_existing' => 0, 'games_new' => 0,
            'expansions' => 0, 'expansions_existing' => 0, 'expansions_new' => 0,
        ],
        'games' => [],
        'expansions' => [],
    ];

    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with($this->collection->bgg_username)->andReturn($fresh);
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')
        ->once()->with(Mockery::type(GameCollection::class), 20, $fresh, Mockery::type('int'))
        ->andReturn(['imported' => [], 'errors' => [], 'remaining_before_import' => 0]);
    $this->mock(BggExpansionImporter::class)->shouldReceive('run')
        ->once()->with(Mockery::type(GameCollection::class), false, $fresh, Mockery::type('int'))
        ->andReturn(['imported' => [], 'pending' => [], 'errors' => []]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    expect($this->collection->fresh()->bgg_sync_status)->toBe('completed')
        ->and($this->collection->fresh()->bgg_sync_games_added)->toBe(0)
        ->and(Cache::has($this->collection->bggPreviewCacheKey()))->toBeFalse();

    $this->travelBack();
})->with(['missing', 'expired', 'changed_username', 'other_collection']);

test('una importación interrumpida no reutiliza la misma vista previa en otro intento', function () {
    $key = $this->collection->bggPreviewCacheKey();
    Cache::put($key, $this->preview, now()->addMinutes(5));

    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')
        ->once()->with(Mockery::type(GameCollection::class), 20, $this->preview, Mockery::type('int'))
        ->andThrow(new RuntimeException('Fallo de prueba'));
    $this->mock(BggExpansionImporter::class)->shouldNotReceive('run');

    $job = new SyncBggCollection($this->collection->id);

    expect(fn () => $job->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    ))->toThrow(RuntimeException::class, 'Fallo de prueba');

    $job->failed(new RuntimeException('Fallo de prueba'));

    expect(Cache::has($key))->toBeFalse()
        ->and($this->collection->fresh()->bgg_sync_status)->toBe('failed');
});
