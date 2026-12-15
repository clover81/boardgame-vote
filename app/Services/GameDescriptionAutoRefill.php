<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GameDescriptionAutoRefill
{
    /** Un mismo fallo se registra como mucho una vez al día, no cada hora. */
    private const FAILURE_LOG_KEY = 'game-descriptions:refill-failure-logged';

    public function refillIfNeeded(): void
    {
        if (! config('services.game_descriptions.auto_refill', false)) {
            return;
        }

        if ($this->jobs()->where('queue', 'descriptions')->exists()) {
            return;
        }

        if (
            $this->failedJobs()
                ->where('queue', 'descriptions')
                ->where('failed_at', '>=', now()->subDay())
                ->exists()
        ) {
            return;
        }

        $exitCode = Artisan::call('games:descriptions-queue', [
            '--limit' => 1,
            '--apply' => true,
        ]);

        // El comando necesita bgg_descripciones_completas.json, que no está en
        // el repositorio: si falta o no es válido, que quede constancia.
        if ($exitCode !== 0 && Cache::add(self::FAILURE_LOG_KEY, true, now()->addDay())) {
            Log::warning('Rellenado automático de descripciones sin éxito', [
                'codigo' => $exitCode,
                'salida' => mb_substr(trim(Artisan::output()), 0, 500),
            ]);
        }
    }

    /** La misma conexión y tabla de la cola que usa el procesador. */
    private function jobs(): Builder
    {
        return DB::connection(config('queue.connections.database.connection'))
            ->table(config('queue.connections.database.table', 'jobs'));
    }

    private function failedJobs(): Builder
    {
        return DB::connection(config('queue.failed.database'))
            ->table(config('queue.failed.table', 'failed_jobs'));
    }
}
