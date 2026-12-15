<?php

use App\Exceptions\BggServiceUnavailable;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggExpansionImporter;
use App\Services\BggGameModeClassifier;
use App\Services\BggService;
use App\Support\BggResponse;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config(['services.bgg.token' => 'token-de-prueba']);
    Sleep::fake();
    // BGG responde 202 con un cuerpo vacío mientras prepara los datos.
    Http::fake(['*' => Http::response('', 202)]);

    $this->collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección',
        'bgg_username' => 'mi-usuario',
    ]);
});

test('la ficha de un juego no se lee de un 202', function () {
    expect(fn () => app(BggService::class)->game(100))
        ->toThrow(BggServiceUnavailable::class, BggResponse::PREPARING_MESSAGE);
});

test('las expansiones nuevas no quedan pendientes por un 202', function () {
    $base = Game::create(['bgg_id' => 1001, 'name' => 'Base', 'min_players' => 1, 'max_players' => 4]);
    $this->collection->games()->attach($base->id);

    // Antes, el 202 se leía como una lista sin detalles y la expansión
    // quedaba pendiente con «BGG no devolvió detalles».
    expect(fn () => app(BggExpansionImporter::class)->run($this->collection, false, [
        'games' => [['bgg_id' => 1001, 'name' => 'Base']],
        'expansions' => [['bgg_id' => 4004, 'name' => 'Expansión nueva']],
    ]))->toThrow(BggServiceUnavailable::class, BggResponse::PREPARING_MESSAGE);
});

test('la clasificación de modos no lee un 202 que persiste tras los reintentos', function () {
    $game = Game::create(['bgg_id' => 1001, 'name' => 'Sin modo', 'min_players' => 1, 'max_players' => 4]);
    $this->collection->games()->attach($game->id);

    expect(fn () => app(BggGameModeClassifier::class)->preview($this->collection))
        ->toThrow(BggServiceUnavailable::class, BggResponse::PREPARING_MESSAGE);
    Http::assertSentCount(5);
});

test('solo un 200 trae los datos', function (int $status, ?string $class) {
    $response = new Illuminate\Http\Client\Response(new Response($status));

    if ($class === null) {
        BggResponse::ensureReady($response);
        expect(true)->toBeTrue();

        return;
    }

    expect(fn () => BggResponse::ensureReady($response))->toThrow($class, $status === 202 ? 'HTTP 202' : "HTTP {$status}.");
})->with([
    [200, null],
    [202, BggServiceUnavailable::class],
    [204, BggServiceUnavailable::class],
    [429, BggServiceUnavailable::class],
    [401, BggServiceUnavailable::class],
    [503, BggServiceUnavailable::class],
    [404, RuntimeException::class],
]);
