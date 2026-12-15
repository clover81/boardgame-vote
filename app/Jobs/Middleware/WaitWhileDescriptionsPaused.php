<?php

namespace App\Jobs\Middleware;

use App\Jobs\GenerateGameDescription;
use Closure;

/**
 * Con la IA desactivada, en pausa o esperando tras un HTTP 429 de OpenAI,
 * el trabajo no se ejecuta ni se da por terminado: vuelve a la cola como
 * copia nueva, antes de gastar cuota del limitador y sin agotar sus
 * intentos.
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
