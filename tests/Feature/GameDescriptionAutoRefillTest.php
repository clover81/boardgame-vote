<?php

use App\Services\GameDescriptionAutoRefill;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('services.game_descriptions.auto_refill', false);
});

test('no repone trabajos si está desactivada', function () {
    Artisan::shouldReceive('call')->never();

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

test('no repone trabajos si la cola ya tiene pendientes', function () {
    config()->set('services.game_descriptions.auto_refill', true);

    DB::table('jobs')->insert([
        'queue' => 'descriptions',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => time(),
        'created_at' => time(),
    ]);

    Artisan::shouldReceive('call')->never();

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

function insertDescriptionFailures(int $count, ?CarbonInterface $at = null): void
{
    foreach (range(1, $count) as $_) {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'descriptions',
            'payload' => '{}',
            'exception' => 'Fallo simulado',
            'failed_at' => $at ?? now(),
        ]);
    }
}

test('un fallo aislado no detiene el rellenado: ese juego se aparta y se sigue', function () {
    config()->set('services.game_descriptions.auto_refill', true);
    insertDescriptionFailures(GameDescriptionAutoRefill::SYSTEMIC_FAILURES - 1);

    Artisan::shouldReceive('call')->once()->andReturn(0);

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

test('varios fallos en un día detienen el rellenado por ser un problema general', function () {
    config()->set('services.game_descriptions.auto_refill', true);
    insertDescriptionFailures(GameDescriptionAutoRefill::SYSTEMIC_FAILURES);

    Artisan::shouldReceive('call')->never();

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

test('los fallos de hace más de un día no cuentan', function () {
    config()->set('services.game_descriptions.auto_refill', true);
    insertDescriptionFailures(GameDescriptionAutoRefill::SYSTEMIC_FAILURES, now()->subDay()->subMinute());

    Artisan::shouldReceive('call')->once()->andReturn(0);

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

test('repone solo un trabajo si está habilitada y no hay bloqueos', function () {
    config()->set('services.game_descriptions.auto_refill', true);

    Artisan::shouldReceive('call')
        ->once()
        ->with('games:descriptions-queue', [
            '--limit' => 1,
            '--apply' => true,
        ])
        ->andReturn(0);

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
});

test('si el comando falla, se registra una vez y no cada hora', function () {
    config()->set('services.game_descriptions.auto_refill', true);
    Log::spy();

    Artisan::shouldReceive('call')->twice()->andReturn(1);
    Artisan::shouldReceive('output')->once()->andReturn('No encuentro el JSON de BGG.');

    app(GameDescriptionAutoRefill::class)->refillIfNeeded();
    app(GameDescriptionAutoRefill::class)->refillIfNeeded();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context) => $context['codigo'] === 1
            && $context['salida'] === 'No encuentro el JSON de BGG.'
    );
});

test('el comando falla con un mensaje claro si falta el JSON o no es válido', function (?string $contents, string $error) {
    $path = base_path('bgg_descripciones_completas.json');
    $backup = is_file($path) ? file_get_contents($path) : null;
    config()->set('services.game_descriptions.enabled', true);

    try {
        @unlink($path);
        if ($contents !== null) {
            file_put_contents($path, $contents);
        }

        $this->artisan('games:descriptions-queue', ['--limit' => 1, '--apply' => true])
            ->expectsOutputToContain($error)
            ->assertFailed();
    } finally {
        @unlink($path);
        if ($backup !== null) {
            file_put_contents($path, $backup);
        }
    }
})->with([
    'sin archivo' => [null, 'No encuentro el JSON de BGG.'],
    'JSON roto' => ['{"id": ', 'El JSON de BGG no es válido'],
    'datos inválidos' => ['[{"id": "x"}]', 'El JSON de BGG contiene un juego con datos inválidos.'],
]);
