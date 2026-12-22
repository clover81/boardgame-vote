<?php

namespace App\Console\Commands;

use App\Services\BggDiscoveryIndex;
use App\Services\BggRequestCooldown;
use App\Services\BggService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RefreshBggDiscovery extends Command
{
    protected $signature = 'bgg:refresh-discovery';

    protected $description = 'Actualiza un lote del índice privado de descubrimiento de BGG.';

    public function handle(BggDiscoveryIndex $index, BggRequestCooldown $cooldown): int
    {
        if (! config('auth.catalog_admin_user_id') || ! config('services.bgg.token')
            || $cooldown->secondsRemaining() > 0 || Cache::has('bgg-discovery-backoff')
            || ! DB::table('bgg_discovery_games')->where(fn ($query) => $query->whereNull('refresh_after')->orWhere('refresh_after', '<=', now()))->exists()) {
            return self::SUCCESS;
        }

        try {
            $index->refresh(app(BggService::class));
        } catch (RuntimeException|ConnectionException $exception) {
            // Evita reintentos cada minuto ante una caída o una credencial inválida.
            Cache::put('bgg-discovery-backoff', true, now()->addMinutes(15));
            report($exception);
        }

        return self::SUCCESS;
    }
}
