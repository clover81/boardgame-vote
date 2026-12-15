<?php

namespace App\Services;

use App\Jobs\GenerateGameDescription;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class GameDescriptionQueueProcessor
{
    /**
     * Procesa un trabajo de la cola de descripciones cada hora. El
     * interruptor general de la IA manda: si está desactivado no se repone
     * ni se procesa nada, y los trabajos pendientes esperan en la cola.
     */
    public function run(): void
    {
        if (! config('services.game_descriptions.enabled')
            || ! config('services.game_descriptions.scheduled', true)) {
            return;
        }

        // En pausa (clave, configuración o saldo de OpenAI) o esperando el
        // Retry-After de un HTTP 429.
        if (GenerateGameDescription::waitSeconds() !== null) {
            return;
        }

        app(GameDescriptionAutoRefill::class)->refillIfNeeded();

        if (! $this->hasAvailableJobs()) {
            return;
        }

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'descriptions',
            '--once' => true,
            '--timeout' => 180,
        ]);
    }

    private function hasAvailableJobs(): bool
    {
        $now = now()->getTimestamp();
        $retryAfter = (int) config(
            'queue.connections.database.retry_after',
            1900
        );

        return DB::connection(
            config('queue.connections.database.connection')
        )
            ->table(config('queue.connections.database.table', 'jobs'))
            ->where('queue', 'descriptions')
            ->where(function ($query) use ($now, $retryAfter) {
                $query->where(function ($available) use ($now) {
                    $available->whereNull('reserved_at')
                        ->where('available_at', '<=', $now);
                })->orWhere(
                    'reserved_at',
                    '<=',
                    $now - $retryAfter
                );
            })
            ->exists();
    }
}
