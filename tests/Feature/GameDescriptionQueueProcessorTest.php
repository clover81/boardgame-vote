<?php

use App\Services\GameDescriptionAutoRefill;
use App\Services\GameDescriptionQueueProcessor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config([
        'services.game_descriptions.enabled' => false,
        'services.game_descriptions.auto_refill' => false,
        'queue.connections.database.retry_after' => 1900,
    ]);
});

test('no inicia el trabajador si no hay descripciones disponibles', function ($scenario) {
    $now = now()->timestamp;

    $job = [
        'queue' => 'descriptions',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => $now,
        'created_at' => $now,
    ];

    if ($scenario === 'other') {
        $job['queue'] = 'default';
    } elseif ($scenario === 'delayed') {
        $job['available_at'] = $now + 3600;
    } elseif ($scenario === 'reserved') {
        $job['reserved_at'] = $now;
    }

    if ($scenario !== 'empty') {
        DB::table('jobs')->insert($job);
    }

    Artisan::shouldReceive('call')->never();

    app(GameDescriptionQueueProcessor::class)->run();

    expect(config('services.game_descriptions.enabled'))
        ->toBeFalse();
})->with([
    'cola vacia' => 'empty',
    'otra cola' => 'other',
    'trabajo aplazado' => 'delayed',
    'trabajo reservado' => 'reserved',
]);

test('procesa trabajos disponibles o reservas caducadas', function (bool $expired) {
    $now = now()->timestamp;

    DB::table('jobs')->insert([
        'queue' => 'descriptions',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => $expired ? $now - 1901 : null,
        'available_at' => $now,
        'created_at' => $now - 2000,
    ]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('queue:work', [
            'connection' => 'database',
            '--queue' => 'descriptions',
            '--once' => true,
            '--timeout' => 180,
        ])
        ->andReturnUsing(function () {
            expect(config('services.game_descriptions.enabled'))
                ->toBeTrue();

            return 0;
        });

    app(GameDescriptionQueueProcessor::class)->run();

    expect(config('services.game_descriptions.enabled'))
        ->toBeFalse();
})->with([false, true]);

test('comprueba la cola despues de la reposicion automatica', function () {
    $this->mock(GameDescriptionAutoRefill::class, function ($mock) {
        $mock->shouldReceive('refillIfNeeded')
            ->once()
            ->andReturnUsing(function () {
                DB::table('jobs')->insert([
                    'queue' => 'descriptions',
                    'payload' => '{}',
                    'attempts' => 0,
                    'reserved_at' => null,
                    'available_at' => now()->timestamp,
                    'created_at' => now()->timestamp,
                ]);
            });
    });

    Artisan::shouldReceive('call')
        ->once()
        ->with('queue:work', [
            'connection' => 'database',
            '--queue' => 'descriptions',
            '--once' => true,
            '--timeout' => 180,
        ])
        ->andReturn(0);

    app(GameDescriptionQueueProcessor::class)->run();
});
