<?php

use App\Exceptions\BggServiceUnavailable;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use App\Services\BggGameModeClassifier;
use App\Services\BggService;
use App\Support\BggResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/*
 * Sin conexión o con el tiempo de espera agotado, Laravel lanza
 * ConnectionException, que no es RuntimeException. Antes, las pantallas que
 * solo capturaban RuntimeException respondían con un error 500. Ninguna
 * prueba llega a BoardGameGeek: la caída se simula con Http::fake.
 */
beforeEach(function () {
    config(['services.bgg.token' => 'token-de-prueba', 'services.bgg.base_url' => 'https://boardgamegeek.com/xmlapi2']);
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds'));

    $this->user = User::factory()->create();
    $this->collection = GameCollection::forceCreate([
        'created_by' => $this->user->id,
        'name' => 'Colección',
        'bgg_username' => 'mi-usuario',
    ]);
    $this->game = Game::create(['bgg_id' => 1001, 'name' => 'Base', 'min_players' => 1, 'max_players' => 4]);
    $this->collection->games()->attach($this->game->id);
});

test('cada servicio de BGG traduce la caída de conexión a BggServiceUnavailable', function (Closure $call) {
    expect(fn () => $call($this))
        ->toThrow(BggServiceUnavailable::class, BggResponse::CONNECTION_MESSAGE);
})->with([
    'buscar' => [fn ($t) => app(BggService::class)->search('catan')],
    'ficha' => [fn ($t) => app(BggService::class)->game(1001)],
    'expansiones de un juego' => [fn ($t) => app(BggService::class)->expansionsForGame(1001)],
    'colección' => [fn ($t) => app(BggCollectionService::class)->preview('mi-usuario')],
    'modos de juego' => [fn ($t) => app(BggGameModeClassifier::class)->preview($t->collection)],
]);

test('la excepción conserva la causa original para el registro', function () {
    try {
        app(BggService::class)->game(1001);
    } catch (BggServiceUnavailable $exception) {
        expect($exception->getPrevious())->toBeInstanceOf(ConnectionException::class);

        return;
    }

    $this->fail('Se esperaba BggServiceUnavailable.');
});

test('las pantallas JSON responden con su aviso 502 y no con un error 500', function (string $uri, string $message) {
    $this->actingAs($this->user)
        ->getJson(str_replace('{game}', (string) $this->game->id, $uri))
        ->assertStatus(502)
        ->assertExactJson(['message' => $message]);
})->with([
    'buscador' => ['/games/bgg/search?q=catan', 'No se ha podido consultar BoardGameGeek.'],
    'ficha de BGG' => ['/games/bgg/2002', 'No se han podido obtener los datos del juego desde BoardGameGeek.'],
    'expansiones del juego' => ['/games/{game}/bgg-expansions', 'No se han podido consultar las expansiones en BoardGameGeek.'],
    'enlazar un juego existente' => ['/games/{game}/bgg-link/search?q=base', 'No se ha podido buscar el juego en BoardGameGeek.'],
]);

test('importar por enlace o buscar devuelve un error de validación', function () {
    $this->actingAs($this->user)
        ->getJson('/games/import/bgg?url=https://boardgamegeek.com/boardgame/2002')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url' => 'No se han podido obtener los datos desde BoardGameGeek.']);

    $this->actingAs($this->user)
        ->getJson('/games/import/bgg/search?query=catan')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['query' => BggResponse::CONNECTION_MESSAGE]);
});

test('importar una expansión vuelve con un error en el formulario', function () {
    $this->actingAs($this->user)
        ->from('/games/'.$this->game->id.'/edit')
        ->post('/games/'.$this->game->id.'/bgg-expansions/3003')
        ->assertRedirect('/games/'.$this->game->id.'/edit')
        ->assertSessionHasErrors(['bgg_expansion' => 'No se ha podido importar la expansión desde BoardGameGeek.']);
});

test('crear un juego con expansiones de BGG explica el fallo y no crea nada', function () {
    $this->actingAs($this->user)
        ->from(route('games.create'))
        ->post(route('games.store'), [
            'name' => 'Juego importado',
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
            'game_modes' => ['competitive'],
            'ideal_player_counts' => [3],
            'collection_ids' => [$this->collection->id],
            'bgg_id' => 2002,
            'bgg_expansion_ids' => [101],
        ])
        ->assertRedirect(route('games.create'))
        ->assertSessionHasErrors(['bgg_expansion_ids' => 'No se han podido consultar las expansiones en BoardGameGeek.']);

    expect(Game::where('bgg_id', 2002)->exists())->toBeFalse();
});

test('la sincronización se detiene ordenadamente al perder la conexión', function () {
    $result = app(BggCollectionImporter::class)->importGames($this->collection, 5, [
        'games' => [['bgg_id' => 2002, 'name' => 'Nuevo']],
        'expansions' => [],
    ]);

    expect($result['stopped'])->toBe('service')
        ->and($result['errors'][0]['error'])->toBe(BggResponse::CONNECTION_MESSAGE);
});

test('las expansiones nuevas de la sincronización tampoco rompen el lote', function () {
    expect(fn () => app(BggExpansionImporter::class)->run($this->collection, false, [
        'games' => [['bgg_id' => 1001, 'name' => 'Base']],
        'expansions' => [['bgg_id' => 4004, 'name' => 'Expansión nueva']],
    ]))->toThrow(BggServiceUnavailable::class, BggResponse::CONNECTION_MESSAGE);
});
