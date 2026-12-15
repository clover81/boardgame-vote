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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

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
    Queue::fake();
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    $job->assertNotFailed();
    $job->assertDeleted();
    Queue::assertPushedOn('descriptions', GenerateGameDescription::class);
    expect(Cache::has(GenerateGameDescription::PAUSE_KEY))->toBeTrue();

    // Mientras dura la pausa, la tarea horaria no procesa nada.
    Artisan::shouldReceive('call')->never();
    app(GameDescriptionQueueProcessor::class)->run();
});

test('sin clave configurada también se pausa sin llamar a la IA', function () {
    config(['services.game_descriptions.api_key' => null]);
    Http::fake();
    Queue::fake();
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    Http::assertNothingSent();
    $job->assertDeleted();
    Queue::assertPushedOn('descriptions', GenerateGameDescription::class);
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

/**
 * Ejecuta el trabajo en un trabajador real, como haría uno lanzado a mano
 * sobre la cola de descripciones.
 */
function runDescriptionWorker(): void
{
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'descriptions',
        '--once' => true,
    ]);
}

test('con la IA desactivada o en pausa un trabajador directo conserva el trabajo', function (string $reason) {
    if ($reason === 'desactivada') {
        config(['services.game_descriptions.enabled' => false]);
    } else {
        Cache::put(GenerateGameDescription::PAUSE_KEY, 'clave rechazada', GenerateGameDescription::PAUSE_SECONDS);
    }
    Http::fake();
    config(['queue.default' => 'database']);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')
        ->onQueue('descriptions');

    // Varias pasadas del trabajador: el trabajo sigue en la cola, sin
    // gastar intentos, y no se marca como fallido.
    foreach (range(1, 3) as $pass) {
        runDescriptionWorker();

        $rows = DB::table('jobs')->where('queue', 'descriptions')->get();
        expect($rows)->toHaveCount(1)
            ->and((int) $rows[0]->attempts)->toBe(0)
            ->and((int) $rows[0]->available_at)->toBeGreaterThanOrEqual(now()->addSeconds(GenerateGameDescription::WAIT_SECONDS - 5)->getTimestamp());

        $this->travel(GenerateGameDescription::WAIT_SECONDS + 1)->seconds();
    }

    Http::assertNothingSent();
    // Esperar no gasta la cuota diaria de la IA.
    expect(RateLimiter::attempts(md5('game-descriptions-ai'.'game-descriptions-day')))->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($this->game->fresh()->description_source)->toBe('bgg')
        ->and($this->game->fresh()->full_description)->toBeNull();
})->with(['desactivada', 'en pausa']);

test('al reactivar la IA el trabajo conservado genera la descripción', function () {
    config(['services.game_descriptions.enabled' => false, 'queue.default' => 'database']);
    Http::fake(['api.openai.com/*' => Http::response([
        'status' => 'completed',
        'output' => [[
            'type' => 'message',
            'content' => [[
                'type' => 'output_text',
                'text' => json_encode([
                    'short_description' => str_repeat('Texto corto. ', 6),
                    'full_description' => str_repeat('Texto largo del juego. ', 8),
                ]),
            ]],
        ]],
    ])]);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')
        ->onQueue('descriptions');

    runDescriptionWorker();
    config(['services.game_descriptions.enabled' => true]);
    $this->travel(GenerateGameDescription::WAIT_SECONDS + 1)->seconds();
    runDescriptionWorker();

    expect(DB::table('jobs')->where('queue', 'descriptions')->count())->toBe(0)
        ->and($this->game->fresh()->description_source)->toBe('generated');
});
