<?php

use App\Exceptions\GameDescriptionFailed;
use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\GameDescriptionGenerator;
use App\Services\GameDescriptionQueueProcessor;
use App\Services\OpenAiCooldown;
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
        'short_description' => 'Descripción original de BGG',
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
    $job->assertReleased(GenerateGameDescription::PAUSE_SECONDS);
    Queue::assertNothingPushed();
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
    $job->assertReleased(GenerateGameDescription::PAUSE_SECONDS);
    Queue::assertNothingPushed();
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
})->with([500, 503]);

test('en una cola síncrona la pausa no repite el trabajo sin fin', function () {
    config(['services.game_descriptions.enabled' => false, 'queue.default' => 'sync']);
    Http::fake();

    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG');

    Http::assertNothingSent();
    expect($this->game->fresh()->description_source)->toBe('bgg');
});

test('un 429 por límite de uso respeta el Retry-After sin gastar intentos', function (?string $header, int $expected) {
    $this->freezeTime();
    Http::fake(['api.openai.com/*' => Http::response(
        ['error' => ['code' => 'rate_limit_exceeded', 'type' => 'requests']],
        429,
        $header === null ? [] : ['Retry-After' => $header]
    )]);
    Queue::fake();
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    // No cuenta como error del juego ni pausa todo el procesamiento.
    $job->assertNotFailed();
    $job->assertReleased($expected);
    Queue::assertNothingPushed();
    expect(Cache::has(GenerateGameDescription::PAUSE_KEY))->toBeFalse()
        ->and(app(OpenAiCooldown::class)->secondsRemaining())->toBe($expected)
        ->and(GenerateGameDescription::waitSeconds())->toBe($expected);

    // Mientras dura la espera, la tarea horaria no procesa nada…
    Artisan::shouldReceive('call')->never();
    app(GameDescriptionQueueProcessor::class)->run();

    // …y al terminar se puede volver a llamar a la IA.
    $this->travel($expected + 1)->seconds();
    expect(GenerateGameDescription::waitSeconds())->toBeNull();
})->with([
    'segundos' => ['20', 20],
    'fecha HTTP' => [fn () => now()->addMinutes(5)->toRfc7231String(), 300],
    'sin cabecera' => [null, OpenAiCooldown::DEFAULT_SECONDS],
]);

test('un 429 posterior más corto no acorta la espera registrada', function () {
    $this->freezeTime();
    Queue::fake();
    Http::fakeSequence('api.openai.com/*')
        ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '600'])
        ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '5']);

    ($this->job)()->handle(app(GameDescriptionGenerator::class));
    ($this->job)()->handle(app(GameDescriptionGenerator::class));

    expect(app(OpenAiCooldown::class)->secondsRemaining())->toBe(600);
});

test('un trabajador directo espera el Retry-After antes de volver a llamar a OpenAI', function () {
    config(['queue.default' => 'database']);
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '120'])]);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')
        ->onQueue('descriptions');

    runDescriptionWorker();
    Http::assertSentCount(1);

    // Antes de que pase la espera, el trabajo sigue en la cola sin llamar.
    $this->travel(121)->seconds();
    $row = DB::table('jobs')->where('queue', 'descriptions')->first();
    expect($row)->not->toBeNull()
        ->and((int) $row->attempts)->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    runDescriptionWorker();
    Http::assertSentCount(2);
});

test('un 429 por saldo agotado pausa un día y no reintenta en minutos', function (string $field) {
    Http::fake(['api.openai.com/*' => Http::response(
        ['error' => [$field => 'insufficient_quota', 'message' => 'You exceeded your current quota']],
        429,
        ['Retry-After' => '20']
    )]);
    Queue::fake();
    $job = ($this->job)();

    $job->handle(app(GameDescriptionGenerator::class));

    $job->assertNotFailed();
    $job->assertReleased(GenerateGameDescription::QUOTA_PAUSE_SECONDS);
    Queue::assertNothingPushed();
    expect(Cache::get(GenerateGameDescription::PAUSE_KEY))->toContain('insufficient_quota')
        ->and(app(OpenAiCooldown::class)->secondsRemaining())->toBe(0);

    // Pasados los 20 s del Retry-After sigue en pausa…
    $this->travel(GenerateGameDescription::PAUSE_SECONDS + 60)->seconds();
    expect(GenerateGameDescription::paused())->toBeTrue();

    // …hasta que se cumple el día.
    $this->travel(GenerateGameDescription::QUOTA_PAUSE_SECONDS)->seconds();
    expect(GenerateGameDescription::paused())->toBeFalse();
})->with(['code', 'type']);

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

        GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')
            ->onQueue('descriptions');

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

test('un fallo definitivo aparta el juego del rellenado durante una semana', function () {
    ($this->respond)(400);
    config(['queue.default' => 'database']);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')->onQueue('descriptions');

    runDescriptionWorker();

    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and(GenerateGameDescription::recentlyFailed($this->game->id))->toBeTrue()
        ->and(Cache::get(GenerateGameDescription::failedGameKey($this->game->id)))->toContain('OpenAI HTTP 400');

    $this->travel(GenerateGameDescription::FAILED_GAME_SECONDS + 1)->seconds();
    expect(GenerateGameDescription::recentlyFailed($this->game->id))->toBeFalse();
});

test('un trabajo antiguo sin propietario sobrevive a la pausa sin duplicarse y libera su bloqueo al terminar', function () {
    config(['services.game_descriptions.enabled' => false, 'queue.default' => 'database']);
    Http::fake();
    $legacy = new GenerateGameDescription($this->game->id, 987654, 'Descripción original de BGG');
    unset($legacy->ownerId);
    dispatch($legacy)->onQueue('descriptions');

    runDescriptionWorker();
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')->onQueue('descriptions');
    $row = DB::table('jobs')->where('queue', 'descriptions')->sole();
    expect((int) $row->attempts)->toBe(0);
    $this->assertDatabaseCount('failed_jobs', 0);

    // Si la ficha cambia durante la pausa, se descarta incluso con la IA apagada.
    $this->game->update(['short_description' => 'Nuevo texto BGG']);
    $this->travel(GenerateGameDescription::WAIT_SECONDS + 1)->seconds();
    runDescriptionWorker();
    $this->assertDatabaseCount('jobs', 0);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Nuevo texto BGG')->onQueue('descriptions');
    $this->assertDatabaseCount('jobs', 1);
    $this->assertDatabaseCount('failed_jobs', 0);
    Http::assertNothingSent();
});

test('aplazar tras un 429 mantiene el bloqueo y los intentos previos del trabajo', function () {
    config(['queue.default' => 'database']);
    Http::fake(['api.openai.com/*' => Http::response(
        ['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '120']
    )]);
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')->onQueue('descriptions');
    DB::table('jobs')->where('queue', 'descriptions')->update(['attempts' => 2]);

    runDescriptionWorker();
    GenerateGameDescription::dispatch($this->game->id, 987654, 'Descripción original de BGG')->onQueue('descriptions');

    $row = DB::table('jobs')->where('queue', 'descriptions')->sole();
    expect((int) $row->attempts)->toBe(2)
        ->and((int) $row->available_at)->toBeGreaterThan(now()->getTimestamp());
    Http::assertSentCount(1);
    $this->assertDatabaseCount('failed_jobs', 0);
});
