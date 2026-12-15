<?php

namespace App\Jobs\Middleware;

use App\Jobs\GenerateGameDescription;
use Closure;

/**
 * Con la IA desactivada o en pausa, el trabajo no se ejecuta ni se da por
 * terminado: vuelve a la cola como copia nueva, antes de gastar cuota del
 * limitador y sin agotar sus intentos.
 */
class WaitWhileDescriptionsPaused
{
    public function handle(GenerateGameDescription $job, Closure $next): mixed
    {
        if (GenerateGameDescription::paused()) {
            $job->postpone(GenerateGameDescription::WAIT_SECONDS);

            return null;
        }

        return $next($job);
    }
}
