<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
    ]);
    $this->url = route('collections.bgg.preview', $this->collection);
    $this->collection->forceFill(['bgg_username' => '  clover81  '])->save();
});

test('the owner can preview the configured BGG collection without importing records', function () {
    $preview = [
        'summary' => [
            'games' => 1, 'games_existing' => 0, 'games_new' => 1,
            'expansions' => 1, 'expansions_existing' => 0, 'expansions_new' => 1,
        ],
        'games' => [['bgg_id' => 100, 'name' => 'Juego nuevo', 'status' => 'new']],
        'expansions' => [['bgg_id' => 200, 'name' => 'Expansión nueva', 'status' => 'new']],
    ];
    $before = $this->collection->fresh()->getAttributes();
    Cache::forget($this->collection->bggPreviewCacheKey());
    $bgg = $this->mock(BggCollectionService::class);

    $bgg->shouldReceive('preview')
        ->once()->with('clover81')->andReturn($preview);

    foreach (['removalCandidates', 'expansionRemovalCandidates'] as $method) {
        $bgg->shouldReceive($method)
            ->once()
            ->withArgs(fn (GameCollection $collection, array $data) => $collection->is($this->collection) && $data === $preview
            )
            ->andReturn([]);
    }

    $this->actingAs($this->user)->getJson($this->url)
        ->assertOk()
        ->assertExactJson([
            'collection' => ['id' => $this->collection->id, 'name' => 'Mi colección'],
            'username' => 'clover81',
            'from_cache' => false,
            ...$preview,
            'removal_candidates' => [],
            'expansion_removal_candidates' => [],
        ]);

    $this->assertDatabaseCount('games', 0);
    $this->assertDatabaseCount('expansions', 0);
    expect($this->collection->fresh()->getAttributes())->toBe($before);
});

test('guests cannot request a BGG collection preview', function () {
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');

    $this->getJson($this->url)->assertUnauthorized();
});

test('another account cannot request a BGG collection preview', function () {
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');

    $this->actingAs(User::factory()->create())->getJson($this->url)
        ->assertForbidden();
});

test('a missing collection returns not found without requesting a BGG preview', function () {
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');

    $this->actingAs($this->user)
        ->getJson(route('collections.bgg.preview', $this->collection->id + 1000))
        ->assertNotFound();
});

test('a missing configured BGG username returns an explanatory validation response', function ($username) {
    $this->collection->forceFill(['bgg_username' => $username])->save();
    $this->mock(BggCollectionService::class)->shouldNotReceive('preview');

    $this->actingAs($this->user)->getJson($this->url)
        ->assertUnprocessable()
        ->assertExactJson(['message' => 'Esta colección no está vinculada a ninguna cuenta de BoardGameGeek.']);
})->with(['not configured' => [null], 'empty' => [''], 'whitespace' => ['   ']]);

test('BGG preview failures return a service unavailable response', function ($message) {
    $this->mock(BggCollectionService::class)->shouldReceive('preview')
        ->once()->with('clover81')->andThrow(new RuntimeException($message));

    $this->actingAs($this->user)->getJson($this->url)
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => $message]);

    $this->assertDatabaseCount('games', 0);
    $this->assertDatabaseCount('expansions', 0);
})->with([
    'collection pending' => ['BGG sigue preparando la colección tras varios intentos.'],
    'BGG error' => ['BGG ha respondido con HTTP 500'],
]);

test('consultas repetidas de vista previa reutilizan caché y no saturan BGG', function () {
    $preview = [
        'games' => [['bgg_id' => 123, 'name' => 'Juego', 'status' => 'existing']],
        'expansions' => [],
        'summary' => [
            'games' => 1, 'games_existing' => 1, 'games_new' => 0,
            'expansions' => 0, 'expansions_existing' => 0, 'expansions_new' => 0,
        ],
    ];

    Cache::forget($this->collection->bggPreviewCacheKey());
    $bgg = $this->mock(BggCollectionService::class);
    $bgg->shouldReceive('preview')->once()->with('clover81')->andReturn($preview);
    $bgg->shouldReceive('removalCandidates')->twice()->andReturn([]);
    $bgg->shouldReceive('expansionRemovalCandidates')->twice()->andReturn([]);

    $this->actingAs($this->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('from_cache', false);

    $this->actingAs($this->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('from_cache', true);
});

test('BGG preview rate limits return HTTP 429', function () {
    $message = 'BGG está limitando temporalmente las consultas (HTTP 429).';

    $this->mock(BggCollectionService::class)
        ->shouldReceive('preview')
        ->once()
        ->with('clover81')
        ->andThrow(new RuntimeException($message));

    $this->actingAs($this->user)
        ->getJson($this->url)
        ->assertStatus(429)
        ->assertJsonPath('retry_after_seconds', 900)
        ->assertJsonPath(
            'message',
            app(BggRetryCooldown::class)->message(900)
        );
});

test('una consulta avanzada vacía no recomienda bajas de juegos ni expansiones', function () {
    $game = Game::create([
        'bgg_id' => 123,
        'name' => 'Juego conservado',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $expansion = $game->expansions()->create(['bgg_id' => 456, 'name' => 'Expansión conservada']);
    $this->collection->games()->attach($game->id);
    $this->collection->expansions()->attach($expansion->id);
    $bgg = $this->mock(BggCollectionService::class);
    $bgg->shouldReceive('preview')->once()->with('clover81')->andReturn([
        'summary' => [
            'games' => 0, 'games_existing' => 0, 'games_new' => 0,
            'expansions' => 0, 'expansions_existing' => 0, 'expansions_new' => 0,
        ],
        'games' => [],
        'expansions' => [],
    ]);
    $bgg->shouldNotReceive('removalCandidates');
    $bgg->shouldNotReceive('expansionRemovalCandidates');

    $this->actingAs($this->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('removal_review_unavailable', true)
        ->assertJsonPath('removal_candidates', [])
        ->assertJsonPath('expansion_removal_candidates', []);

    expect($this->collection->games()->count())->toBe(1)
        ->and($this->collection->expansions()->count())->toBe(1);
});
