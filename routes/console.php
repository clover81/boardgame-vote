<?php

use App\Services\GameDescriptionQueueProcessor;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    app(GameDescriptionQueueProcessor::class)->run();
})
    ->name('procesar-descripciones-bgg')
    ->hourly()
    ->when(function () {
        // No procesar si la cuota diaria de IA está agotada.
        $limiter = app(RateLimiter::class);
        $dailyKey = md5('game-descriptions-aigame-descriptions-day');

        return $limiter->remaining($dailyKey, 30) > 0
            && $limiter->availableIn(
                'laravel_throttles_exceptions:openai-game-descriptions'
            ) === 0;
    })
    ->withoutOverlapping(10);
