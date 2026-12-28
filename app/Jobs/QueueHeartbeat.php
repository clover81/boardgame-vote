<?php

namespace App\Jobs;

use App\Services\AppStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Latido de la cola: lo encola cada minuto la tarea programada y, al
 * ejecutarse, deja la hora en la caché. Si la hora se queda vieja, el
 * proceso que envía correos y avisos al móvil está parado.
 */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(AppStatus $status): void
    {
        $status->recordQueueBeat();
    }
}
