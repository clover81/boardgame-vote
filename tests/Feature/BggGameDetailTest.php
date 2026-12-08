<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->bggGame = [
        'bgg_id' => 371942,
        'name' => 'The White Castle',
        'image_url' => null,
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942',
    ];
});

test('BGG detail matches a manual title only in the current users collections', function ($kind, $matches) {
    $game = Game::create([
        'name' => $kind === 'different-name' ? 'White Castle' : 'The White Castle',
        'bgg_id' => $kind === 'different-id' ? 999 : null,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    if ($kind !== 'unassigned') {
        $collection = GameCollection::create([
            'created_by' => $kind === 'foreign' ? User::factory()->create()->id : $this->user->id,
            'name' => 'Colección',
        ]);
        $game->collections()->attach($collection);
    }

    $before = $game->fresh()->load('collections')->toArray();
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(371942)->andReturn($this->bggGame);

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertOk()
        ->assertExactJson([
            'game' => $this->bggGame,
            'existing_game' => null,
            'legacy_game' => $matches ? ['id' => $game->id, 'name' => $game->name] : null,
        ]);

    expect($game->fresh()->load('collections')->toArray())->toBe($before);
})->with([
    'owned manual game' => ['owned', true],
    'another users manual game' => ['foreign', false],
    'manual game without collections' => ['unassigned', false],
    'similar name is not an exact match' => ['different-name', false],
    'same name with a different BGG ID' => ['different-id', false],
]);

test('a BGG ID match takes priority over an owned manual game with the same title', function () {
    $manualGame = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
    ]);
    $manualGame->collections()->attach($collection);
    $linkedGame = Game::create([
        'name' => 'Título local de la ficha BGG',
        'bgg_id' => 371942,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $foreignCollection = GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección de otra cuenta',
    ]);
    $linkedGame->collections()->attach([$collection->id, $foreignCollection->id]);

    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(371942)->andReturn($this->bggGame);

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertOk()
        ->assertExactJson([
            'game' => $this->bggGame,
            'existing_game' => [
                'id' => $linkedGame->id,
                'name' => $linkedGame->name,
                'collection_ids' => [$collection->id],
            ],
            'legacy_game' => null,
        ]);

    expect($manualGame->fresh()->bgg_id)->toBeNull();
});

test('BGG detail service errors keep the existing JSON error response', function () {
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(371942)->andThrow(new RuntimeException('BGG no disponible.'));

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertStatus(502)
        ->assertExactJson([
            'message' => 'No se han podido obtener los datos del juego desde BoardGameGeek.',
        ]);
});

test('BGG detail requires authentication', function () {
    $this->mock(BggService::class)->shouldNotReceive('game');

    $this->getJson(route('games.bgg.show', 371942))->assertUnauthorized();
});

test('BGG detail omits cached zero complexity without discarding its description', function () {
    config(['services.bgg.token' => 'test']);
    Http::preventStrayRequests();
    Http::fake();

    $cached = $this->bggGame + [
        'complexity' => 0.0,
        'min_playtime' => 45,
        'max_playtime' => 0,
        'playing_time' => 0,
        'description' => 'Original BGG description',
    ];
    Cache::put('bgg-game-v2-371942', $cached, now()->addHour());

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertOk()
        ->assertJsonPath('game.complexity', null)
        ->assertJsonPath('game.min_playtime', 45)
        ->assertJsonPath('game.max_playtime', null)
        ->assertJsonPath('game.playing_time', null)
        ->assertJsonPath('game.description', $cached['description']);

    expect(Cache::get('bgg-game-v2-371942'))->toBe($cached);
    Http::assertNothingSent();
});

test('BGG detail normalizes difficulty and playtime from fresh XML', function ($weight, $expected, $min, $max, $expectedMin, $expectedMax) {
    config(['services.bgg.token' => 'test', 'services.bgg.base_url' => 'https://bgg.test/xmlapi2']);
    Http::preventStrayRequests();
    Http::fake([
        'https://bgg.test/xmlapi2/thing*' => Http::response(<<<XML
            <items>
                <item id="371942">
                    <name type="primary" value="The White Castle" />
                    <minplaytime value="{$min}" />
                    <maxplaytime value="{$max}" />
                    <statistics><ratings><averageweight value="{$weight}" /></ratings></statistics>
                </item>
            </items>
            XML),
    ]);

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertOk()
        ->assertJsonPath('game.complexity', $expected)
        ->assertJsonPath('game.min_playtime', $expectedMin)
        ->assertJsonPath('game.max_playtime', $expectedMax);

    expect(Cache::get('bgg-game-v2-371942')['complexity'])->toBe($expected);
    $linked = app(BggService::class)->gameForLink(371942);
    expect($linked['min_playtime'])->toBe($expectedMin)
        ->and($linked['max_playtime'])->toBe($expectedMax);
    Http::assertSentCount(2);
})->with([
    'unrated without playtime' => ['0', null, 0, 0, null, null],
    'rated with a valid range' => ['2.547', 2.55, 45, 60, 45, 60],
    'maximum only' => ['0', null, 0, 60, null, 60],
    'reversed range' => ['0', null, 90, 45, null, null],
    'oversized maximum' => ['2.5', 2.5, 45, 65536, 45, null],
    'oversized minimum' => ['6', null, 65536, 90, null, 90],
    'valid storage limits' => ['4.5', 4.5, 1, 65535, 1, 65535],
    'malformed numeric values' => ['2.5oops', null, '45oops', 60, null, 60],
]);

test('cached oversized durations are normalized without a new BGG request', function () {
    config(['services.bgg.token' => 'test']);
    Http::preventStrayRequests();
    Http::fake();

    $cached = $this->bggGame + [
        'min_playtime' => 65536,
        'max_playtime' => 90,
        'playing_time' => 65536,
        'complexity' => 5.1,
    ];
    Cache::put('bgg-game-v2-371942', $cached, now()->addHour());

    $game = app(BggService::class)->game(371942);

    expect($game['min_playtime'])->toBeNull()
        ->and($game['max_playtime'])->toBe(90)
        ->and($game['playing_time'])->toBeNull()
        ->and($game['complexity'])->toBeNull();

    expect(Cache::get('bgg-game-v2-371942'))->toBe($cached);
    Http::assertNothingSent();
});

test('BGG detail exposes only valid ideal counts for the manual form', function (int $min, int $max, array $suggestions, array $expected) {
    $this->mock(BggService::class)->shouldReceive('game')
        ->once()->with(371942)->andReturn([
            ...$this->bggGame,
            'min_players' => $min,
            'max_players' => $max,
            'suggested_ideal_player_counts' => $suggestions,
        ]);

    $this->actingAs($this->user)->getJson(route('games.bgg.show', 371942))
        ->assertOk()
        ->assertJsonPath('game.suggested_ideal_player_counts', $expected);
})->with([
    'supported range' => [2, 4, [1, 2, '3', 3, 4, 5, '3+', true], [2, 3, 4]],
    'upper limit' => [1, 25, [20, 21, 25], [20]],
    'invalid range' => [5, 2, [2, 3], []],
]);
