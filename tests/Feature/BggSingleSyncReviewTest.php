<?php

use App\Jobs\SyncBggCollection;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->collection = GameCollection::forceCreate([
        'created_by' => $this->user->id,
        'name' => 'Colección BGG',
        'bgg_username' => 'usuario_bgg',
        'bgg_sync_status' => 'pending',
    ]);
    $this->owned = Game::create([
        'bgg_id' => 101,
        'name' => 'Juego que sigue en BGG',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->removed = Game::create([
        'bgg_id' => 102,
        'name' => 'Posible baja de juego',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->expansion = $this->owned->expansions()->create([
        'bgg_id' => 201,
        'name' => 'Posible baja de expansión',
    ]);
    $this->collection->games()->attach([$this->owned->id, $this->removed->id]);
    $this->collection->expansions()->attach($this->expansion->id);
});

test('la sincronización guarda posibles bajas sin nuevas consultas ni desvinculaciones', function () {
    $preview = [
        'games' => [['bgg_id' => 101, 'name' => $this->owned->name, 'status' => 'existing']],
        'expansions' => [],
    ];
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('usuario_bgg')->andReturn($preview);
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')
        ->once()->with(Mockery::type(GameCollection::class), 20, $preview, Mockery::type('int'))
        ->andReturn(['imported' => [], 'errors' => [], 'remaining_before_import' => 0]);
    $this->mock(BggExpansionImporter::class)->shouldReceive('run')
        ->once()->with(Mockery::type(GameCollection::class), false, $preview, Mockery::type('int'))
        ->andReturn(['imported' => [], 'pending' => [], 'errors' => []]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_status)->toBe('completed')
        ->and($saved->bgg_sync_report['removal_candidates'])->toHaveCount(1)
        ->and($saved->bgg_sync_report['removal_candidates'][0]['id'])->toBe($this->removed->id)
        ->and($saved->bgg_sync_report['expansion_removal_candidates'])->toHaveCount(1)
        ->and($saved->bgg_sync_report['expansion_removal_candidates'][0]['id'])->toBe($this->expansion->id);
    expect($saved->games()->count())->toBe(2)
        ->and($saved->expansions()->count())->toBe(1);

    $this->actingAs($this->user)->get(route('collections.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('collections.0.bgg_sync_report.removal_candidates.0.id', $this->removed->id)
        ->where('collections.0.bgg_sync_report.expansion_removal_candidates.0.id', $this->expansion->id));

    // Una retirada manual posterior no debe seguir apareciendo al recargar.
    $this->collection->games()->detach($this->removed->id);
    $this->collection->expansions()->detach($this->expansion->id);

    $this->get(route('collections.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('collections.0.bgg_sync_report.removal_candidates', 0)
            ->has('collections.0.bgg_sync_report.expansion_removal_candidates', 0));
    $this->assertDatabaseHas('games', ['id' => $this->removed->id]);
    $this->assertDatabaseHas('expansions', ['id' => $this->expansion->id]);
});

test('una lista BGG vacía no genera un informe engañoso de bajas', function () {
    $preview = ['games' => [], 'expansions' => []];
    $this->mock(BggCollectionService::class)->shouldReceive('preview')->once()->andReturn($preview);
    $this->mock(BggCollectionImporter::class)->shouldReceive('importGames')->once()
        ->andReturn(['imported' => [], 'errors' => [], 'remaining_before_import' => 0]);
    $this->mock(BggExpansionImporter::class)->shouldReceive('run')->once()
        ->andReturn(['imported' => [], 'pending' => [], 'errors' => []]);

    (new SyncBggCollection($this->collection->id))->handle(
        app(BggCollectionImporter::class),
        app(BggExpansionImporter::class),
        app(BggCollectionService::class)
    );

    $saved = $this->collection->fresh();
    expect($saved->bgg_sync_report['removal_review_unavailable'])->toBeTrue()
        ->and($saved->bgg_sync_report)->not->toHaveKey('removal_candidates');
    expect($saved->games()->count())->toBe(2)
        ->and($saved->expansions()->count())->toBe(1);
});
