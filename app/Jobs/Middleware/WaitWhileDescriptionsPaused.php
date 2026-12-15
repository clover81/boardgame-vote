<?php

namespace App\Jobs\Middleware;

use App\Jobs\GenerateGameDescription;
use Closure;

/**
 * Con la IA desactivada, en pausa o esperando tras un HTTP 429 de OpenAI,
 * el trabajo no se ejecuta ni se da por terminado: se aplaza en la cola
 * de base de datos sin consumir cuota ni intentos.
 */
class WaitWhileDescriptionsPaused
{
    public function handle(GenerateGameDescription $job, Closure $next): mixed
    {
        $wait = GenerateGameDescription::waitSeconds();

        if ($wait !== null) {
            $job->postpone($wait);

            return null;
        }

        return $next($job);
    }
}
