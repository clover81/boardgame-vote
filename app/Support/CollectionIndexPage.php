<?php

namespace App\Support;

use App\Models\GameCollection;
use App\Services\BggRetryCooldown;
use App\Services\BggSyncRecoveryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Colecciones propias con su estado de sincronización con BGG y colecciones
 * públicas de otras cuentas.
 */
final class CollectionIndexPage
{
    public static function render(
        Request $request,
        BggSyncRecoveryService $recovery,
        BggRetryCooldown $cooldown
    ): Response {
        // Recuperar solicitudes antiguas sin trabajo asociado solo cuando
        // el propietario consulta sus colecciones. No hace falta un cron.
        $recovery->recoverForUser((int) $request->user()->id);

        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    $request->user()->id
                )
                ->withCount([
                    'games' => fn ($query) => $query
                        ->where('games.is_active', true),
                ])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(
                    fn ($collection) => [
                        'id' => $collection->id,

                        'name' => $collection->name,

                        'bgg_username' => $collection->bgg_username,
                        'bgg_sync_status' => $collection->bgg_sync_status ?? 'idle',
                        'bgg_sync_started_at' => $collection->bgg_sync_started_at,
                        'bgg_last_synced_at' => $collection->bgg_last_synced_at,
                        'bgg_sync_error' => $collection->bgg_sync_error,
                        'bgg_retry_until' => $cooldown->retryUntil($collection),
                        'bgg_sync_until' => $cooldown->syncUntil($collection),
                        'bgg_sync_games_added' => (int) $collection->bgg_sync_games_added,
                        'bgg_sync_expansions_added' => (int) $collection->bgg_sync_expansions_added,
                        'bgg_sync_expansions_pending' => (int) $collection->bgg_sync_expansions_pending,
                        'bgg_sync_report' => self::bggSyncReport($collection),

                        'is_default' => $collection->is_default,

                        'is_public' => (bool) $collection->is_public,

                        'games_count' => $collection->games_count,
                    ]
                )
                ->values();

        // Solo colecciones publicas de otras cuentas, en modo lectura.
        // No compartimos credenciales BGG ni datos internos de sincronizacion.
        // Las recargas de estado de BGG solo piden las colecciones propias.
        $friendCollections = fn () => GameCollection::query()
            ->select(['id', 'name', 'created_by'])
            ->where('created_by', '!=', $request->user()->id)
            ->where('is_public', true)
            ->with('creator:id,name')
            ->withCount(['games as games_count' => fn ($query) => $query
                ->where('is_active', true)])
            ->orderBy('name')
            ->get()
            ->map(fn ($collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'owner_name' => $collection->creator->name ?? 'Usuario',
                'games_count' => (int) $collection->games_count,
            ])
            ->values();

        return Inertia::render('collections/index', [
            'collections' => $collections,
            'friendCollections' => $friendCollections,

            'publicCatalogPath' => $collections->contains('is_public', true)
                && $request->user()->catalog_share_token
                    ? route('catalog.public', [
                        'token' => $request->user()->catalog_share_token,
                    ], false)
                    : null,
        ]);
    }

    /** @return array<string, mixed>|null */
    private static function bggSyncReport(GameCollection $collection): ?array
    {
        /** @var array<string, mixed>|null $report */
        $report = $collection->bgg_sync_report;

        if ($report === null || $collection->bgg_sync_status !== 'completed') {
            return $report;
        }

        // Conservar el informe histórico, pero no ofrecer bajas de elementos
        // que ya no están asociados o cuyo identificador BGG ha cambiado.
        /** @var list<array{id: int, bgg_id: int, name: string}> $games */
        $games = $report['removal_candidates'] ?? [];
        if ($games !== []) {
            $current = $collection->games()
                ->whereIn('games.id', array_column($games, 'id'))
                ->pluck('games.bgg_id', 'games.id');
            $report['removal_candidates'] = array_values(array_filter(
                $games,
                fn (array $candidate) => (int) $current->get($candidate['id']) === $candidate['bgg_id']
            ));
        }

        /** @var list<array{id: int, bgg_id: int, name: string, game_id: int}> $expansions */
        $expansions = $report['expansion_removal_candidates'] ?? [];
        if ($expansions !== []) {
            $current = $collection->expansions()
                ->whereIn('expansions.id', array_column($expansions, 'id'))
                ->pluck('expansions.bgg_id', 'expansions.id');
            $report['expansion_removal_candidates'] = array_values(array_filter(
                $expansions,
                fn (array $candidate) => (int) $current->get($candidate['id']) === $candidate['bgg_id']
            ));
        }

        return $report;
    }
}
