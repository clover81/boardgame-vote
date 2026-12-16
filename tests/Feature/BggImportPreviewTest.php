<?php

use App\Models\Game;
use App\Models\User;
use App\Services\BggService;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->bggGame = [
        'bgg_id' => 371942,
        'name' => 'The White Castle',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942',
    ];
    $this->expansions = [['bgg_id' => 420, 'name' => 'Matcha']];
});

test('BGG previews accept IDs and official URLs without importing records', function ($input) {
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
    $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn($this->expansions);

    $this->actingAs($this->user)
        ->getJson(route('games.import-bgg', ['url' => $input]))
        ->assertOk()
        ->assertExactJson([
            'game' => [...$this->bggGame, 'expansions' => $this->expansions],
            'existing_game' => null,
        ]);

    $this->assertDatabaseCount('games', 0);
    $this->assertDatabaseCount('expansions', 0);
})->with([
    'numeric ID' => ['371942'],
    'ID with whitespace' => [' 371942 '],
    'canonical URL' => ['https://boardgamegeek.com/boardgame/371942'],
    'URL with title and query' => ['https://boardgamegeek.com/boardgame/371942/the-white-castle?test=1'],
    'www over HTTP' => ['http://www.boardgamegeek.com/boardgame/371942/'],
    'uppercase host and scheme' => ['HTTPS://BOARDGAMEGEEK.COM/boardgame/371942'],
]);

test('invalid BGG preview inputs are rejected before contacting the service', function ($input) {
    $service = $this->mock(BggService::class);
    $service->shouldNotReceive('game');
    $service->shouldNotReceive('expansionsForGame');

    $this->actingAs($this->user)
        ->getJson(route('games.import-bgg', ['url' => $input]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'url' => 'Introduce una URL válida de BoardGameGeek o un ID numérico.',
        ]);
})->with([
    'zero' => ['0'],
    'overflow ID' => ['99999999999999999999999'],
    'overflow URL' => ['https://boardgamegeek.com/boardgame/99999999999999999999999'],
    'negative ID' => ['-371942'],
    'text' => ['The White Castle'],
    'foreign host' => ['https://example.com/boardgame/371942'],
    'host suffix' => ['https://boardgamegeek.com.example.com/boardgame/371942'],
    'misleading user info' => ['https://boardgamegeek.com@example.com/boardgame/371942'],
    'nonweb protocol' => ['ftp://boardgamegeek.com/boardgame/371942'],
    'wrong resource' => ['https://boardgamegeek.com/boardgameexpansion/371942'],
    'malformed URL' => ['http://['],
]);

test('BGG preview service errors return a generic validation message', function ($stage) {
    $service = $this->mock(BggService::class);

    if ($stage === 'game') {
        $service->shouldReceive('game')->once()->with(371942)
            ->andThrow(new RuntimeException('Detalle interno del fallo.'));
        $service->shouldNotReceive('expansionsForGame');
    } else {
        $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
        $service->shouldReceive('expansionsForGame')->once()->with(371942)
            ->andThrow(new RuntimeException('Detalle interno del fallo.'));
    }

    $this->actingAs($this->user)
        ->getJson(route('games.import-bgg', ['url' => '371942']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'url' => 'No se han podido obtener los datos desde BoardGameGeek.',
        ]);

    $this->assertDatabaseCount('games', 0);
})->with(['game', 'expansions']);

test('previewing an existing BGG game preserves manually edited data and expansions', function () {
    $game = Game::create([
        'bgg_id' => 371942,
        'name' => 'Nombre editado',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'short_description' => 'Descripción editada',
        'additional_information' => 'Información editada',
        'youtube_url' => 'https://example.com/tutorial-manual',
    ]);
    $expansion = $game->expansions()->create(['name' => 'Expansión editada', 'notes' => 'Notas propias']);
    $beforeGame = $game->fresh()->getAttributes();
    $beforeExpansion = $expansion->fresh()->getAttributes();
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
    $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn($this->expansions);

    $this->actingAs($this->user)
        ->getJson(route('games.import-bgg', ['url' => '371942']))
        ->assertOk()
        ->assertJsonPath('existing_game.id', $game->id)
        ->assertJsonPath('game.expansions', $this->expansions);

    expect($game->fresh()->getAttributes())->toBe($beforeGame)
        ->and($expansion->fresh()->getAttributes())->toBe($beforeExpansion);
    $this->assertDatabaseCount('games', 1);
    $this->assertDatabaseCount('expansions', 1);
});

test('BGG preview does not modify a legacy game', function (bool $partial) {
    $legacy = Game::create([
        'name' => 'Nombre editado manualmente',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $before = $legacy->fresh()->getAttributes();

    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')
        ->once()->with(371942)->andReturn($partial ? ['name' => $this->bggGame['name']] : $this->bggGame);
    $service->shouldReceive('expansionsForGame')
        ->once()->with(371942)->andReturn([]);

    $this->actingAs($this->user)
        ->getJson(route('games.import-bgg', ['url' => '371942']))
        ->assertOk()
        ->assertJsonPath('existing_game.id', $legacy->id)
        ->assertJsonPath('existing_game.bgg_id', null);

    expect($legacy->fresh()->getAttributes())->toBe($before);
})->with(['full BGG data' => false, 'partial cached data' => true]);

test('BGG preview prefers the exact identifier over older links even when inactive', function (bool $active) {
    $fields = ['min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive'];
    Game::create([...$fields, 'name' => 'Manual', 'bgg_url' => $this->bggGame['bgg_url']]);
    Game::create([...$fields, 'name' => 'Otra ficha', 'bgg_id' => 999, 'bgg_url' => $this->bggGame['bgg_url']]);
    $linked = Game::create([...$fields, 'name' => 'Vinculado', 'bgg_id' => 371942, 'is_active' => $active]);
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
    $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn([]);

    $response = $this->actingAs($this->user)->getJson(route('games.import-bgg', ['url' => '371942']));
    if ($active) {
        $response->assertOk()->assertJsonPath('existing_game.id', $linked->id);
    } else {
        $response->assertUnprocessable()->assertJsonPath('errors.url.0', Game::INACTIVE_COLLECTION_MESSAGE);
    }
})->with([true, false]);

test('BGG preview validates legacy URLs and never overrides a different ID', function ($url, $id, $matches) {
    $game = Game::create([
        'name' => 'Ficha anterior',
        'bgg_id' => $id,
        'bgg_url' => $url,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
    $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn([]);

    $response = $this->actingAs($this->user)->getJson(route('games.import-bgg', ['url' => '371942']))->assertOk();
    if ($matches) {
        $response->assertJsonPath('existing_game.id', $game->id);
    } else {
        $response->assertJsonPath('existing_game', null);
    }
    expect($game->refresh()->bgg_id)->toBe($id);
})->with([
    'different ID' => ['https://boardgamegeek.com/boardgame/371942', 999, false],
    'foreign host' => ['https://example.com/boardgame/371942/title', null, false],
    'query only' => ['https://boardgamegeek.com/?next=/boardgame/371942/title', null, false],
    'longer ID' => ['https://boardgamegeek.com/boardgame/3719420/title', null, false],
    'suffix' => ['https://boardgamegeek.com/boardgame/371942abc', null, false],
    'query and fragment' => ['https://www.boardgamegeek.com/boardgame/371942?ref=collection#top', null, true],
    'title' => ['HTTP://BOARDGAMEGEEK.COM/boardgame/371942/the-white-castle', null, true],
]);

test('BGG preview reports ambiguous manual links without selecting or changing a game', function () {
    foreach (['', '/the-white-castle'] as $suffix) {
        Game::create([
            'name' => 'Manual'.$suffix,
            'bgg_url' => $this->bggGame['bgg_url'].$suffix,
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
        ]);
    }
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn($this->bggGame);
    $service->shouldReceive('expansionsForGame')->once()->with(371942)->andReturn([]);

    $this->actingAs($this->user)->getJson(route('games.import-bgg', ['url' => '371942']))
        ->assertUnprocessable()->assertJsonValidationErrors('url');
    expect(Game::whereNull('bgg_id')->count())->toBe(2);
});

test('BGG preview rejects conflicting service data before requesting expansions', function ($field, $value) {
    $service = $this->mock(BggService::class);
    $service->shouldReceive('game')->once()->with(371942)->andReturn([...$this->bggGame, $field => $value]);
    $service->shouldNotReceive('expansionsForGame');

    $this->actingAs($this->user)->getJson(route('games.import-bgg', ['url' => '371942']))
        ->assertUnprocessable()->assertJsonValidationErrors('url');
})->with([
    'different ID' => ['bgg_id', 999],
    'different URL' => ['bgg_url', 'https://boardgamegeek.com/boardgame/999'],
]);
