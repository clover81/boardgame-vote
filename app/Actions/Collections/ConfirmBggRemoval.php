<?php

namespace App\Actions\Collections;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Retira de una colección vinculada a BGG un juego o una expansión que ya
 * no figura como propio en BGG. Solo se aplica si dos consultas a BGG
 * coinciden y la sincronización no ha cambiado mientras tanto; la ficha y
 * el historial se conservan.
 *
 * @phpstan-import-type CollectionPreview from BggCollectionService
 */
final class ConfirmBggRemoval
{
    private const string SYNC_CHANGED = 'La sincronización cambió durante la comprobación. Actualiza la vista previa de BGG y vuelve a intentarlo.';

    private const string RATE_LIMITED = 'BGG ha limitado temporalmente las consultas (HTTP 429). Espera unos minutos antes de confirmar la baja. No se ha modificado nada.';

    public function __construct(private readonly BggCollectionService $bgg) {}

    public function game(GameCollection $collection, Game $game): BggRemovalOutcome
    {
        if (empty($collection->bgg_username)) {
            return BggRemovalOutcome::failed('La colección no está vinculada a BGG.');
        }

        // El juego debe pertenecer a esta colección.
        abort_unless(
            $collection->games()
                ->where('games.id', $game->id)
                ->exists(),
            404
        );

        $bggId = (int) $game->bgg_id;

        if ($bggId <= 0) {
            return BggRemovalOutcome::failed('Este juego no tiene identificador BGG.');
        }

        if ($this->syncInProgress($collection)) {
            return BggRemovalOutcome::failed('Hay una sincronización en curso.');
        }

        try {
            [$first, $second] = $this->previews($collection);
        } catch (\Throwable $exception) {
            report($exception);

            return BggRemovalOutcome::failed(
                BggRetryCooldown::isRateLimitMessage($exception->getMessage())
                    ? self::RATE_LIMITED
                    : 'No se ha podido verificar la baja con BGG. No se ha modificado nada.'
            );
        }

        $firstIds = self::sortedIds($first['games']);
        $secondIds = self::sortedIds($second['games']);

        // Exigir dos listas completas y coincidentes.
        if (empty($firstIds) || $firstIds !== $secondIds) {
            return BggRemovalOutcome::failed('BGG ha devuelto resultados diferentes. No se ha aplicado la baja por seguridad.');
        }

        // Si vuelve a estar en BGG, no podemos retirarlo.
        if (in_array($bggId, $secondIds, true)) {
            return BggRemovalOutcome::failed('Este juego vuelve a aparecer como propio en BGG. No se ha retirado.');
        }

        // Desvincular únicamente esta colección.
        // La ficha, otras colecciones y el historial se conservan.
        if (! $this->detachUnlessSyncChanged(
            $collection,
            fn (GameCollection $current) => $current->games()->detach($game->id)
        )) {
            return BggRemovalOutcome::failed(self::SYNC_CHANGED);
        }

        Cache::put($collection->bggPreviewCacheKey(), $second, now()->addMinutes(5));

        return BggRemovalOutcome::removed(
            "El juego {$game->name} se ha retirado de tu colección en esta aplicación. Su ficha e historial se conservan."
                .self::orphanedExpansionsNotice($collection, $game, $second)
        );
    }

    public function expansion(GameCollection $collection, Expansion $expansion): BggRemovalOutcome
    {
        if (empty($collection->bgg_username)) {
            return BggRemovalOutcome::failed('Esta colección no está vinculada a BGG.');
        }

        // La expansión debe estar vinculada a esta colección.
        abort_unless(
            $collection->expansions()
                ->where('expansions.id', $expansion->id)
                ->exists(),
            404
        );

        $bggId = (int) $expansion->bgg_id;

        if ($bggId <= 0) {
            return BggRemovalOutcome::failed('La expansión no tiene identificador BGG.');
        }

        if ($this->syncInProgress($collection)) {
            return BggRemovalOutcome::failed('Hay una sincronización en curso.');
        }

        try {
            [$first, $second] = $this->previews($collection);
        } catch (\Throwable $exception) {
            report($exception);

            return BggRemovalOutcome::failed(
                BggRetryCooldown::isRateLimitMessage($exception->getMessage())
                    ? self::RATE_LIMITED
                    : 'No se pudo verificar la baja en BGG. No se ha modificado nada.'
            );
        }

        $firstIds = self::sortedIds($first['expansions']);
        $secondIds = self::sortedIds($second['expansions']);

        // Puede no quedar ninguna expansión en BGG. Eso es válido:
        // exigimos listas de expansiones idénticas y, además, una lista
        // no vacía y estable de juegos propios en ambas respuestas.
        $firstGames = self::sortedIds($first['games']);
        $secondGames = self::sortedIds($second['games']);

        if (
            $firstIds !== $secondIds ||
            empty($firstGames) ||
            $firstGames !== $secondGames
        ) {
            return BggRemovalOutcome::failed('BGG ha devuelto resultados inconsistentes. No se ha aplicado la baja.');
        }

        // Si la expansión vuelve a aparecer como propia,
        // no permitir retirarla.
        if (in_array($bggId, $secondIds, true)) {
            return BggRemovalOutcome::failed('La expansión sigue marcada como propia en BGG.');
        }

        // Eliminar solo la asociación con esta colección.
        if (! $this->detachUnlessSyncChanged(
            $collection,
            fn (GameCollection $current) => $current->expansions()->detach($expansion->id)
        )) {
            return BggRemovalOutcome::failed(self::SYNC_CHANGED);
        }

        Cache::put($collection->bggPreviewCacheKey(), $second, now()->addMinutes(5));

        return BggRemovalOutcome::removed(
            "La expansión {$expansion->name} se ha retirado de tu colección en esta aplicación. Su ficha se conserva."
        );
    }

    // Evitar cambios mientras se sincroniza.
    private function syncInProgress(GameCollection $collection): bool
    {
        $collection->refresh();

        return in_array(
            $collection->bgg_sync_status,
            ['pending', 'running'],
            true
        );
    }

    /**
     * La vista previa reciente procede de una consulta BGG real y sirve como
     * primera prueba; la segunda SIEMPRE se consulta directamente a BGG. Sin
     * caché se hacen dos consultas independientes separadas unos segundos.
     *
     * @return array{0: CollectionPreview, 1: CollectionPreview}
     */
    private function previews(GameCollection $collection): array
    {
        /** @var CollectionPreview|mixed $first */
        $first = Cache::get($collection->bggPreviewCacheKey());
        if (! is_array($first)) {
            $first = $this->bgg->preview($collection->bgg_username);
            sleep(5);
        }

        /** @var CollectionPreview $first */
        return [$first, $this->bgg->preview($collection->bgg_username)];
    }

    /**
     * @param  list<array{bgg_id: int, ...}>  $items
     * @return list<int>
     */
    private static function sortedIds(array $items): array
    {
        $ids = array_map('intval', array_column($items, 'bgg_id'));
        sort($ids);

        return $ids;
    }

    /**
     * Desvincula bajo bloqueo, salvo que otra sincronización haya empezado
     * o terminado durante las consultas a BGG.
     *
     * @param  callable(GameCollection): mixed  $detach
     */
    private function detachUnlessSyncChanged(GameCollection $collection, callable $detach): bool
    {
        return DB::transaction(function () use ($collection, $detach) {
            $current = GameCollection::query()
                ->lockForUpdate()
                ->findOrFail($collection->id);

            $fields = ['bgg_username', 'bgg_sync_status', 'bgg_sync_started_at', 'bgg_last_synced_at'];

            if ($collection->only($fields) !== $current->only($fields)) {
                return false;
            }

            $detach($current);

            return true;
        });
    }

    /**
     * Las expansiones del juego retirado no se quitan en silencio: alguien
     * puede tener una expansión sin su juego base. Las que siguen en BGG
     * quedan pendientes de juego base; las que ya no están se ofrecen para
     * retirar con su propia confirmación.
     *
     * @param  array{expansions: list<array{bgg_id: int, ...}>, ...}  $preview
     */
    private static function orphanedExpansionsNotice(GameCollection $collection, Game $game, array $preview): string
    {
        $expansions = $collection->expansions()
            ->where('expansions.game_id', $game->id)
            ->orderBy('expansions.name')
            ->get(['expansions.name', 'expansions.bgg_id']);

        if ($expansions->isEmpty()) {
            return '';
        }

        $ownedIds = array_fill_keys(array_map('intval', array_column($preview['expansions'], 'bgg_id')), true);
        [$identified, $unknown] = $expansions->partition(
            fn ($expansion) => $expansion->bgg_id !== null
        );
        [$owned, $gone] = $identified->partition(
            fn ($expansion) => isset($ownedIds[(int) $expansion->bgg_id])
        );
        $names = fn ($list) => $list->pluck('name')->join(', ', ' y ');

        $notice = '';
        if ($owned->isNotEmpty()) {
            $notice .= ' Se conserva'.($owned->count() === 1 ? '' : 'n').' '.$names($owned)
                .': sigue'.($owned->count() === 1 ? '' : 'n').' en tu BGG y quedará'.($owned->count() === 1 ? '' : 'n')
                .' pendiente'.($owned->count() === 1 ? '' : 's').' de su juego base.';
        }
        if ($gone->isNotEmpty()) {
            $notice .= ' '.$names($gone).' ya no figura'.($gone->count() === 1 ? '' : 'n')
                .' en tu BGG: puedes retirarla'.($gone->count() === 1 ? '' : 's').' desde la revisión de bajas.';
        }

        if ($unknown->isNotEmpty()) {
            $notice .= ' Se conserva'.($unknown->count() === 1 ? '' : 'n').' '.$names($unknown)
                .'. No se pudo comprobar su estado en BGG por falta de identificador.';
        }

        return $notice;
    }
}
