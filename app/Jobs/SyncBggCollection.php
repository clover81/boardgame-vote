<?php

namespace App\Jobs;

use App\Models\GameCollection;
use App\Services\BggCollectionImporter;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use App\Services\BggRetryCooldown;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncBggCollection implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // No lanzar dos sincronizaciones simultáneas
    // para la misma colección.
    public int $uniqueFor = 3600;

    // Una sincronización completa puede tardar.
    public int $timeout = 1800;

    public int $tries = 1;

    public const MAX_BATCHES = 20;

    /**
     * Hora límite única para todo el trabajo, contada desde el inicio de
     * handle(): consulta de la colección, juegos y expansiones. Deja margen
     * bajo $timeout para guardar. Al agotarse, la sincronización se detiene
     * de forma ordenada y la siguiente continúa donde se quedó.
     */
    public const TOTAL_BUDGET_SECONDS = 26 * 60;

    /** Tiempo que los juegos dejan libre para las expansiones. */
    public const EXPANSIONS_RESERVE_SECONDS = 5 * 60;

    /** Por debajo de este margen no se empiezan las expansiones. */
    public const MIN_EXPANSIONS_SECONDS = 90;

    public function __construct(
        public int $collectionId
    ) {}

    public function uniqueId(): string
    {
        return 'bgg-collection-'.$this->collectionId;
    }

    public function displayName(): string
    {
        return 'SyncBggCollection '.$this->uniqueId();
    }

    public function handle(
        BggCollectionImporter $gamesImporter,
        BggExpansionImporter $expansionsImporter,
        BggCollectionService $collections
    ): void {
        // Antes de cualquier consulta a BGG: la vista previa también cuenta.
        $deadline = now()->getTimestamp() + self::TOTAL_BUDGET_SECONDS;

        $collection = GameCollection::findOrFail(
            $this->collectionId
        );

        if (! $collection->bgg_username) {
            throw new RuntimeException(
                'La colección no tiene una cuenta BGG vinculada.'
            );
        }

        $report = [
            'games_added' => [],
            'expansions_added' => [],
            'expansions_pending' => [],
            'games_errors' => [],
            'expansions_errors' => [],
        ];

        $collection->forceFill([
            'bgg_sync_status' => 'running',
            'bgg_sync_started_at' => now(),
            'bgg_sync_error' => null,
            'bgg_sync_games_added' => 0,
            'bgg_sync_expansions_added' => 0,
            'bgg_sync_expansions_pending' => 0,
            'bgg_sync_report' => $report,
        ])->save();

        // Consume a recent preview for this collection and BGG username once.
        // Its existing five-minute TTL is not extended by the import.
        // Removal confirmations still perform their own fresh BGG verification.
        /** @var array{games: list<array{bgg_id: int, name: string, ...}>, expansions: list<array{bgg_id: int, name: string, ...}>, ...}|null $preview */
        $preview = Cache::pull($collection->bggPreviewCacheKey());
        $preview ??= $collections->preview(trim((string) $collection->bgg_username));

        $gamesPreview = $preview;
        $stopAt = $deadline - self::EXPANSIONS_RESERVE_SECONDS;
        $totalGames = 0;
        $completed = false;
        $remaining = 0;

        // Importar juegos base por lotes. El tope (20 × 20 fichas nuevas) y
        // el presupuesto de tiempo protegen de los límites de BGG y del
        // tiempo máximo del proceso; otra sincronización sigue donde se
        // quedó esta.
        for ($batch = 1; $batch <= self::MAX_BATCHES; $batch++) {
            // La vista previa o el lote anterior pueden haber agotado el plazo.
            // El importador también escribe asociaciones antes de consultar fichas.
            if (now()->getTimestamp() >= $deadline) {
                $this->finishPartial(
                    $collection,
                    $report,
                    'Se ha agotado el tiempo para revisar los juegos. Vuelve a sincronizar para continuar.',
                    ['bgg_sync_games_added' => $totalGames],
                );

                return;
            }

            $result = $gamesImporter->importGames(
                $collection,
                20,
                $gamesPreview,
                $stopAt
            );

            // Las fichas reutilizadas también son altas de la colección,
            // pero no cuentan como fichas nuevas para avanzar los lotes.
            $imported = count($result['imported']);
            $added = array_merge($result['associated'] ?? [], $result['imported']);
            $totalGames += count($added);

            // Fichas desactivadas: la misma lista en cada lote.
            if (($result['inactive'] ?? []) !== []) {
                $report['games_inactive'] = $result['inactive'];
            }

            if ($added !== [] || ! empty($result['errors'])) {
                $report['games_added'] = array_merge(
                    $report['games_added'],
                    $added
                );

                $report['games_errors'] = array_merge(
                    $report['games_errors'],
                    $result['errors']
                );

                $collection->forceFill([
                    'bgg_sync_games_added' => $totalGames,
                    'bgg_sync_report' => $report,
                ])->save();
            }

            $invalidIds = array_column(array_filter(
                $result['errors'],
                fn (array $error) => $error['invalid_player_range'] ?? false
            ), 'bgg_id');

            if (count($invalidIds) !== count($result['errors'])) {
                throw new RuntimeException(
                    'Error importando juegos BGG: '
                        .json_encode($result['errors'])
                );
            }

            $processed = $imported + count($invalidIds);
            $remaining = $result['remaining_before_import'] - $processed;
            if ($remaining <= 0) {
                $completed = true;
                break;
            }

            if ($invalidIds !== []) {
                $gamesPreview['games'] = array_values(array_filter(
                    $gamesPreview['games'],
                    fn (array $game) => ! in_array((int) $game['bgg_id'], $invalidIds, true)
                ));
            }

            // Sin tiempo para otro juego: parada ordenada.
            if (($result['stopped'] ?? null) === 'time') {
                break;
            }

            if ($processed === 0) {
                throw new RuntimeException(
                    'La importación no ha avanzado.'
                );
            }
        }

        if (! $completed) {
            $this->finishPartial(
                $collection,
                $report,
                "Se han añadido {$totalGames} juegos, pero en BGG quedan unos {$remaining} más. "
                    .'Vuelve a sincronizar para seguir: lo ya añadido no se repite. '
                    .'Las expansiones se revisarán después.',
                ['bgg_sync_games_added' => $totalGames],
            );

            return;
        }

        // Juegos completos, pero sin tiempo para empezar las expansiones.
        if (now()->getTimestamp() + self::MIN_EXPANSIONS_SECONDS > $deadline) {
            $this->finishPartial(
                $collection,
                $report,
                "Se han añadido {$totalGames} juegos y no quedan más en BGG, pero no ha dado tiempo a revisar las expansiones. "
                    .'Vuelve a sincronizar para seguir: lo ya añadido no se repite.',
                ['bgg_sync_games_added' => $totalGames],
            );

            return;
        }

        // Importar únicamente las expansiones
        // que el usuario posee en BGG.
        $expansions = $expansionsImporter->run(
            $collection,
            false,
            $preview,
            $deadline
        );

        $report['expansions_added'] = array_merge($expansions['associated'] ?? [], $expansions['imported']);
        $totalExpansions = count($report['expansions_added']);
        $report['expansions_pending'] = $expansions['pending'];
        $report['expansions_errors'] = $expansions['errors'];

        $collection->forceFill([
            'bgg_sync_expansions_added' => $totalExpansions,
            'bgg_sync_expansions_pending' => count($expansions['pending']),
            'bgg_sync_report' => $report,
        ])->save();

        if (! empty($expansions['errors'])) {
            throw new RuntimeException(
                'Error importando expansiones BGG: '
                    .json_encode($expansions['errors'])
            );
        }

        // La pausa puede ocurrir al consultar BGG o al guardar las fichas.
        if (($expansions['stopped'] ?? null) === 'time') {
            $unchecked = $expansions['unchecked'] ?? 0;
            $this->finishPartial(
                $collection,
                $report,
                ($unchecked === 1 ? 'Queda 1 expansión' : "Quedan {$unchecked} expansiones")
                    .' por procesar. Vuelve a sincronizar para continuar. Se conserva lo ya añadido.',
                [
                    'bgg_sync_games_added' => $totalGames,
                    'bgg_sync_expansions_added' => $totalExpansions,
                    'bgg_sync_expansions_pending' => count($expansions['pending']),
                ],
            );

            return;
        }

        if ($report['games_errors'] !== []) {
            throw new RuntimeException(
                'Se procesaron los juegos y las expansiones disponibles. Algunos juegos quedaron pendientes por un rango de jugadores inválido en BGG.'
            );
        }

        if (now()->getTimestamp() >= $deadline) {
            $this->finishPartial(
                $collection,
                $report,
                'Se ha guardado el progreso. Vuelve a sincronizar para revisar las bajas.',
                ['bgg_sync_games_added' => $totalGames],
            );

            return;
        }

        // El informe reutiliza la misma consulta que la importación. No
        // confirma ni aplica bajas, ni realiza otra petición a BGG.
        // Una lista de juegos vacía no permite una revisión fiable de bajas.
        if ($preview['games'] !== []) {
            $report['removal_candidates'] = BggCollectionService::removalCandidatesFromPreview($collection, $preview);
            $report['expansion_removal_candidates'] = BggCollectionService::expansionRemovalCandidatesFromPreview($collection, $preview);
        } else {
            $report['removal_review_unavailable'] = true;
        }

        $collection->forceFill([
            'bgg_sync_report' => $report,
            'bgg_sync_status' => 'completed',
            'bgg_last_synced_at' => now(),
            'bgg_sync_error' => null,
            'bgg_sync_games_added' => $totalGames,
            'bgg_sync_expansions_added' => $totalExpansions,
        ])->save();

        Cache::forget($collection->bggPreviewCacheKey());

        Log::info('Sincronización BGG completada', [
            'collection_id' => $collection->id,
            'username' => $collection->bgg_username,
            'games_added' => $totalGames,
            'expansions_added' => $totalExpansions,
            'expansions_pending' => count($expansions['pending']),
        ]);
    }

    /**
     * Parada ordenada con elementos aún por añadir: no es un fallo. Se
     * guarda lo añadido y se explica cómo seguir; la revisión de bajas
     * espera a una sincronización completa.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, int>  $counts
     */
    private function finishPartial(GameCollection $collection, array $report, string $message, array $counts): void
    {
        $collection->forceFill([
            'bgg_sync_status' => 'partial',
            'bgg_sync_error' => $message,
            'bgg_sync_report' => $report,
            ...$counts,
        ])->save();

        Log::info('Sincronización BGG detenida con elementos pendientes', [
            'collection_id' => $collection->id,
            'mensaje' => $message,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $message = $exception?->getMessage()
            ?? 'La sincronización ha fallado.';

        if (BggRetryCooldown::isRateLimitMessage($message)) {
            $collection = GameCollection::find($this->collectionId);

            if ($collection) {
                app(BggRetryCooldown::class)->register($collection);
            }
        }

        GameCollection::query()
            ->whereKey($this->collectionId)
            ->update([
                'bgg_sync_status' => 'failed',
                'bgg_sync_error' => mb_substr($message, 0, 1000),
            ]);

        Log::error('Sincronización BGG fallida', [
            'collection_id' => $this->collectionId,
            'error' => $message,
        ]);
    }
}
