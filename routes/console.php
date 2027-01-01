<?php

use App\Jobs\QueueHeartbeat;
use App\Services\AppStatus;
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

// Recordatorio 4 horas antes de que venza el plazo para confirmar asistencia.
Schedule::command('meetups:send-reminders')
    ->name('recordatorios-quedadas')
    ->everyTenMinutes()
    ->withoutOverlapping(10);

// Plazos de votación: recordatorio 4 horas antes y cierre al vencer.
Schedule::command('availability:process-deadlines')
    ->name('plazos-disponibilidad')
    ->everyTenMinutes()
    ->withoutOverlapping(10);

Schedule::command('polls:process-deadlines')
    ->name('plazos-votaciones')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Una sola petición de hasta 20 juegos por minuto, respetando la pausa global de BGG.
Schedule::command('bgg:refresh-discovery')
    ->name('descubrir-juegos-bgg')
    ->everyMinute()
    ->withoutOverlapping(10);

// Latido para «Estado de la app»: demuestra que las tareas programadas y la
// cola funcionan. Si alguno se para, el administrador lo ve en Ajustes.
Schedule::call(function () {
    app(AppStatus::class)->recordSchedulerBeat();
    QueueHeartbeat::dispatch();
})
    ->name('latido-estado')
    ->everyMinute()
    ->withoutOverlapping(5);

// Si algo deja de funcionar, avisa al administrador por correo (una vez por problema).
Schedule::command('app:watch-status')
    ->name('vigilar-estado')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
