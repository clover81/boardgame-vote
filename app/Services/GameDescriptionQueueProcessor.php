<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class GameDescriptionQueueProcessor
{
    public function run(): void
    {
        $previousEnabled = config('services.game_descriptions.enabled');

        config()->set('services.game_descriptions.enabled', true);

        try {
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
        } finally {
            config()->set(
                'services.game_descriptions.enabled',
                $previousEnabled
            );
        }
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
