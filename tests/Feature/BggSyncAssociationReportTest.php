<?php

use App\Jobs\SyncBggCollection;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use App\Services\BggService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección BGG',
        'bgg_username' => 'usuario_bgg',
        'bgg_sync_status' => 'pending',
    ]);
    $this->game = Game::create([
        'bgg_id' => 101,
        'name' => 'Juego con ficha local',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->expansion = $this->game->expansions()->create([
        'bgg_id' => 201,
        'name' => 'Expansión con ficha local',
    ]);
    $this->preview = [
        'games' => [['bgg_id' => 101, 'name' => 'Nombre BGG del juego']],
        'expansions' => [['bgg_id' => 201, 'name' => 'Nombre BGG de la expansión']],
    ];
    Http::fake();
});

test('la sincronización contabiliza las fichas reutilizadas una sola vez', function () {
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->twice()->with('usuario_bgg')->andReturn($this->preview);
    $this->mock(BggService::class)->shouldNotReceive('game');

    $job = new SyncBggCollection($this->collection->id);
    $run = fn () => $job->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );
    $run();

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_status)->toBe('completed')
        ->and($saved->bgg_sync_games_added)->toBe(1)
        ->and($saved->bgg_sync_expansions_added)->toBe(1)
        ->and($saved->bgg_sync_report['games_added'])->toHaveCount(1)
        ->and($saved->bgg_sync_report['expansions_added'])->toHaveCount(1);

    // MySQL puede reorganizar las claves de los objetos JSON.
    $gameEntry = $saved->bgg_sync_report['games_added'][0];
    $expansionEntry = $saved->bgg_sync_report['expansions_added'][0];

    ksort($gameEntry);
    ksort($expansionEntry);

    expect($gameEntry)->toBe([
        'bgg_id' => 101,
        'id' => $this->game->id,
        'name' => $this->game->name,
        'reused' => true,
    ])->and($expansionEntry)->toBe([
        'bgg_id' => 201,
        'game_id' => $this->game->id,
        'id' => $this->expansion->id,
        'name' => $this->expansion->name,
        'reused' => true,
    ]);

    $run();
    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_games_added)->toBe(0)
        ->and($saved->bgg_sync_expansions_added)->toBe(0)
        ->and($saved->bgg_sync_report['games_added'])->toBe([])
        ->and($saved->bgg_sync_report['expansions_added'])->toBe([])
        ->and($saved->games()->count())->toBe(1)
        ->and($saved->expansions()->count())->toBe(1);
    $this->assertDatabaseCount('games', 1);
    $this->assertDatabaseCount('expansions', 1);
    Http::assertNothingSent();
});

test('el informe incluye tanto las fichas reutilizadas como las nuevas', function () {
    $this->preview['games'][] = ['bgg_id' => 102, 'name' => 'Juego nuevo'];
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('usuario_bgg')->andReturn($this->preview);
    $this->mock(BggService::class)->shouldReceive('game')->once()->with(102)->andReturn([
        'bgg_id' => 102,
        'name' => 'Juego nuevo',
        'min_players' => 1,
        'max_players' => 4,
    ]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_games_added)->toBe(2)
        ->and(array_column($saved->bgg_sync_report['games_added'], 'bgg_id'))->toBe([101, 102])
        ->and($saved->games()->count())->toBe(2);
});

test('conserva las altas de fichas existentes cuando falla una importación posterior', function () {
    $this->preview['games'][] = ['bgg_id' => 102, 'name' => 'Juego nuevo'];
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('usuario_bgg')->andReturn($this->preview);
    $this->mock(BggService::class)->shouldReceive('game')->once()->with(102)
        ->andThrow(new RuntimeException('BGG ha respondido con HTTP 500'));
    $this->mock(BggExpansionImporter::class)->shouldNotReceive('run');

    $job = new SyncBggCollection($this->collection->id);
    expect(fn () => $job->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    ))->toThrow(RuntimeException::class, 'Error importando juegos BGG');
    $job->failed(new RuntimeException('Error importando juegos BGG'));

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_status)->toBe('failed')
        ->and($saved->bgg_sync_games_added)->toBe(1)
        ->and($saved->bgg_sync_report['games_added'][0]['reused'])->toBeTrue()
        ->and($saved->bgg_sync_report['games_errors'])->toHaveCount(1)
        ->and($saved->games()->count())->toBe(1);
});

test('la simulación de expansiones no informa asociaciones que no se han realizado', function () {
    $this->collection->games()->attach($this->game->id);
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');

    $result = app(BggExpansionImporter::class)->run($this->collection, true, $this->preview);

    expect($result['existing'])->toHaveCount(1)
        ->and($result['associated'])->toBe([])
        ->and($this->collection->expansions()->count())->toBe(0);
    Http::assertNothingSent();
});

test('las altas de fichas existentes no adelantan el procesamiento de los lotes nuevos', function () {
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('usuario_bgg')->andReturn($this->preview);
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')
        ->twice()->andReturn(
            [
                'associated' => [['id' => 11, 'bgg_id' => 101, 'name' => 'Existente', 'reused' => true]],
                'imported' => [['id' => 12, 'bgg_id' => 102, 'name' => 'Nuevo A']],
                'errors' => [],
                'remaining_before_import' => 2,
            ],
            [
                'associated' => [],
                'imported' => [['id' => 13, 'bgg_id' => 103, 'name' => 'Nuevo B']],
                'errors' => [],
                'remaining_before_import' => 1,
            ]
        );
    $this->mock(BggExpansionImporter::class)->shouldReceive('run')->once()
        ->andReturn(['imported' => [], 'pending' => [], 'errors' => []]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_status)->toBe('completed')
        ->and($saved->bgg_sync_games_added)->toBe(3)
        ->and(array_column($saved->bgg_sync_report['games_added'], 'bgg_id'))->toBe([101, 102, 103]);
});
