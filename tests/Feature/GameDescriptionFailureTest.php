<?php

use App\Exceptions\GameDescriptionFailed;
use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\GameDescriptionGenerator;
use App\Services\GameDescriptionQueueProcessor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.game_descriptions.enabled' => true,
        'services.game_descriptions.scheduled' => true,
        'services.game_descriptions.api_key' => 'sk-test',
    ]);

    $owner = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $owner->id, 'name' => 'Mi colección']);
    $this->game = Game::create([
        'bgg_id' => 987654,
        'name' => 'Juego de prueba',
        'min_players' => 2,
        'max_players' => 4,
        'short_description' => 'Original BGG',
        'description_source' => 'bgg',
        'is_active' => true,
    ]);
    $collection->games()->attach($this->game->id);

    $this->job = fn () => (new GenerateGameDescription($this->game->id, 987654, 'Descripción original de BGG'))
        ->withFakeQueueInteractions();
    $this->respond = fn (int $status) => Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'x', 'type' => 'y']], $status)]);
});

test('el estado HTTP decide el tipo de fallo', function (int $status, string $kind) {
    expect(GameDescriptionFailed::kindForStatus($status))->toBe($kind);
})->with([
    [401, 'config'], [403, 'config'],
    [400, 'permanent'], [404, 'permanent'], [422, 'permanent'],
    [429, 'rate_limit'],
    [408, 'transient'], [500, 'transient'], [503, 'transient'],
]);

test('una petición inválida falla sin reintentos', function () {
    ($this->respond)(400);
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    $job->assertFailed();
    $job->assertNotReleased();
    expect(Cache::has(GenerateGameDescription::PAUSE_KEY))->toBeFalse();
});

test('una clave rechazada pausa el procesamiento y conserva el trabajo', function () {
    ($this->respond)(401);
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    $job->assertNotFailed();
    $job->assertReleased(GenerateGameDescription::PAUSE_SECONDS);
    expect(Cache::has(GenerateGameDescription::PAUSE_KEY))->toBeTrue();

    // Mientras dura la pausa, la tarea horaria no procesa nada.
    Artisan::shouldReceive('call')->never();
    app(GameDescriptionQueueProcessor::class)->run();
});

test('sin clave configurada también se pausa sin llamar a la IA', function () {
    config(['services.game_descriptions.api_key' => null]);
    Http::fake();
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    Http::assertNothingSent();
    $job->assertReleased(GenerateGameDescription::PAUSE_SECONDS);
    expect(Cache::has(GenerateGameDescription::PAUSE_KEY))->toBeTrue();
});

test('un error del proveedor se reintenta pocas veces y cada vez más espaciado', function (int $status) {
    ($this->respond)($status);
    $job = ($this->job)();

    expect(fn () => $job->handle(app(GameDescriptionGenerator::class)))
        ->toThrow(GameDescriptionFailed::class, "OpenAI HTTP {$status}");

    $job->assertNotFailed();
    expect($job->maxExceptions)->toBe(3)
        ->and($job->backoff())->toBe([3600, 10800, 21600]);
})->with([500, 503, 429]);
