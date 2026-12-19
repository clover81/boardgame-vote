<?php

namespace App\Actions\Collections;

use App\Jobs\SyncBggCollection;
use App\Models\GameCollection;
use App\Services\BggRetryCooldown;
use App\Services\BggSyncRecoveryService;

/**
 * Envía a la cola la sincronización con BGG de una colección vinculada,
 * respetando las esperas tras un límite de BGG o una sincronización
 * reciente. Si no se puede, devuelve el motivo.
 */
final class StartBggSync
{
    public function __construct(
        private readonly BggRetryCooldown $cooldown,
        private readonly BggSyncRecoveryService $recovery,
    ) {}

    public function handle(int $ownerId, GameCollection $collection): ?string
    {
        // Comprobar que tiene una cuenta BGG vinculada.
        if (empty($collection->bgg_username)) {
            return 'Esta colección no está vinculada a BGG.';
        }

        // La sincronización necesita una cola real.
        if (config('queue.default') === 'sync') {
            return 'Debes configurar una cola de trabajos.';
        }

        $remaining = $this->cooldown->secondsRemaining($collection);

        if ($remaining > 0) {
            return $this->cooldown->message($remaining);
        }

        // La recuperación no depende de visitar previamente el listado.
        // Solo revisar la colección autorizada y volver a leer su estado.
        $this->recovery->recoverForUser($ownerId, (int) $collection->id);
        $collection->refresh();

        $syncRemaining = $this->cooldown->syncSecondsRemaining($collection);

        if ($syncRemaining > 0) {
            return $this->cooldown->syncMessage($syncRemaining);
        }

        // Comprobar también la fecha en la actualización atómica: otro
        // trabajador podría haber terminado después de cargar la colección.
        $cutoff = now()->subSeconds(BggRetryCooldown::SUCCESS_SECONDS);
        $updated = GameCollection::query()
            ->whereKey($collection->id)
            ->whereNotIn('bgg_sync_status', [
                'pending',
                'running',
            ])
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('bgg_last_synced_at')
                    ->orWhere('bgg_last_synced_at', '<=', $cutoff);
            })
            ->update([
                'bgg_sync_status' => 'pending',
                'bgg_sync_error' => null,
            ]);

        if ($updated === 0) {
            $current = $collection->fresh();
            if ($current !== null) {
                $syncRemaining = $this->cooldown->syncSecondsRemaining($current);
                if ($syncRemaining > 0) {
                    return $this->cooldown->syncMessage($syncRemaining);
                }
            }

            return 'Ya hay una sincronización pendiente o en curso.';
        }

        try {
            SyncBggCollection::dispatch($collection->id);
        } catch (\Throwable $exception) {
            report($exception);

            GameCollection::query()
                ->whereKey($collection->id)
                ->where('bgg_sync_status', 'pending')
                ->update([
                    'bgg_sync_status' => 'failed',
                    'bgg_sync_error' => 'No se pudo enviar la sincronización a la cola.',
                ]);

            return 'No se pudo iniciar la sincronización.';
        }

        return null;
    }
}
