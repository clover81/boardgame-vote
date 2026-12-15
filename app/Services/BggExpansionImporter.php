<?php

namespace App\Services;

use App\Models\Expansion;
use App\Models\GameCollection;
use App\Support\BggResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * @phpstan-type ExpansionEntry array{bgg_id: int, name: string, game_id: int, base_game: string}
 */
class BggExpansionImporter
{
    private const INACTIVE_BASE = 'El juego base está desactivado. La expansión queda pendiente sin modificar la colección.';

    public function __construct(
        private BggCollectionService $collections
    ) {}

    /**
     * @param  array{
     *     games: list<array{bgg_id: int, ...}>,
     *     expansions: list<array{bgg_id: int, name: string, ...}>,
     *     ...
     * }|null  $preview
     * @return array{
     *     total_bgg: int,
     *     ready: list<ExpansionEntry>,
     *     imported: list<array{bgg_id: int, name: string, game_id: int, base_game: string, id: int}>,
     *     existing: list<array{bgg_id: int, name: string}>,
     *     associated?: list<array{id: int, bgg_id: int, name: string, game_id: int, reused: true}>,
     *     pending: list<array{bgg_id: int, name: string, reason: string, possible_bases?: list<int>}>,
     *     errors: list<array{bgg_id: int, name: string, game_id: int, base_game: string, error: string}>,
     *     stopped?: 'time',
     *     unchecked?: int
     * }
     *
     * Con $stopAt (marca de tiempo), no se empieza una consulta a BGG que
     * podría no terminar a tiempo: las expansiones nuevas sin consultar
     * quedan pendientes ('stopped' => 'time') para la siguiente
     * sincronización.
     */
    public function run(
        GameCollection $collection,
        bool $dryRun = true,
        ?array $preview = null,
        ?int $stopAt = null
    ): array {
        $username = trim((string) $collection->bgg_username);

        if ($username === '') {
            throw new RuntimeException(
                'La colección no está vinculada a BGG.'
            );
        }

        // Reutilizar la consulta inicial si está disponible.
        $preview ??= $this->collections->preview($username);

        $ownedExpansions = $preview['expansions'];

        $ownedBaseIds = array_fill_keys(
            array_map(
                'intval',
                array_column($preview['games'], 'bgg_id')
            ),
            true
        );

        // Juegos que pertenecen a esta colección
        // y siguen marcados como propios en BGG.
        $localBases = [];
        $inactiveBases = [];

        foreach (
            $collection->games()
                ->get(['games.id', 'games.bgg_id', 'games.name', 'games.is_active']) as $game
        ) {
            $bggId = (int) $game->bgg_id;

            if ($bggId > 0 && isset($ownedBaseIds[$bggId])) {
                if (! $game->is_active) {
                    $inactiveBases[$bggId] = (int) $game->id;

                    continue;
                }

                $localBases[$bggId] = [
                    'id' => $game->id,
                    'name' => $game->name,
                ];
            }
        }

        // Consultar detalles únicamente de expansiones nuevas.
        // Las existentes se reutilizan sin volver a consultar sus fichas.
        $ids = array_map(
            'intval',
            array_column($ownedExpansions, 'bgg_id')
        );

        $existingExpansions = Expansion::query()
            ->whereIn('bgg_id', $ids)
            ->get(['id', 'bgg_id', 'game_id', 'name', 'is_active'])
            ->keyBy('bgg_id');

        $existingIds = $existingExpansions->keys()
            ->map(fn ($id) => (int) $id)
            ->all();

        $inactiveBaseGameIds = array_flip($inactiveBases);
        $ownedBaseGameIds = array_fill_keys(
            array_map('intval', array_column($localBases, 'id')),
            true
        );

        // Expansiones ya asociadas a esta colección: si su juego base se
        // retiró, se conservan y se explican como pendientes de su base.
        $associatedIds = array_fill_keys(
            $collection->expansions()->allRelatedIds()->map(fn ($id) => (int) $id)->all(),
            true
        );

        $newIds = array_values(array_diff($ids, $existingIds));

        $unfetched = [];
        $details = $newIds === []
          ? []
          : $this->fetchDetails($newIds, $stopAt, $unfetched);
        $unfetched = array_fill_keys($unfetched, true);

        // Mientras se consultaba BGG, otra sincronización pudo crear alguna
        // de las expansiones nuevas: una segunda consulta agrupada las
        // recoge todas. La escritura sigue protegida con bloqueos.
        if ($newIds !== []) {
            $existingExpansions = $existingExpansions->union(
                Expansion::query()
                    ->whereIn('bgg_id', $newIds)
                    ->get(['id', 'bgg_id', 'game_id', 'name', 'is_active'])
                    ->keyBy('bgg_id')
            );
        }

        $result = [
            'total_bgg' => count($ownedExpansions),
            'ready' => [],
            'imported' => [],
            'existing' => [],
            'associated' => [],
            'pending' => [],
            'errors' => [],
        ];

        foreach ($ownedExpansions as $item) {
            $bggId = (int) $item['bgg_id'];

            // Respetar expansiones registradas previamente, incluidas las
            // creadas por otra importación mientras se consultaba BGG.
            $existingExpansion = $existingExpansions->get($bggId);

            if ($existingExpansion) {
                // Una ficha desactivada conserva su estado: no se asocia ni
                // se reactiva. Queda pendiente para revisarla.
                if (! $existingExpansion->is_active) {
                    $result['pending'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                        'reason' => 'La ficha de la expansión está desactivada en la aplicación: no se ha asociado ni reactivado.',
                    ];

                    continue;
                }

                if (isset($inactiveBaseGameIds[(int) $existingExpansion->game_id])) {
                    $result['pending'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                        'reason' => self::INACTIVE_BASE,
                    ];

                    continue;
                }

                // La expansión solo puede asociarse si su juego base
                // pertenece a esta colección y está marcado como propio en BGG.
                if (! isset(
                    $ownedBaseGameIds[(int) $existingExpansion->game_id]
                )) {
                    $result['pending'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                        'reason' => isset($associatedIds[(int) $existingExpansion->id])
                            ? 'Se conserva en tu colección, pero su juego base ya no está en ella.'
                            : 'El juego base no pertenece a esta colección.',
                    ];

                    continue;
                }

                // Asociar la expansión a esta colección,
                // sin duplicarla ni modificar su ficha.
                // En modo simulación no se guarda nada.
                if (! $dryRun) {
                    $saved = DB::transaction(function () use (
                        $collection,
                        $existingExpansion,
                        $bggId,
                        $localBases
                    ) {
                        $baseId = (int) $existingExpansion->game_id;

                        // Mantener el mismo orden de bloqueo en ambas ramas.
                        $base = DB::table('games')->where('id', $baseId)
                            ->lockForUpdate()->first(['bgg_id', 'is_active']);

                        if ($base === null || ! $base->is_active || (int) ($localBases[(int) $base->bgg_id]['id'] ?? 0) !== $baseId) {
                            return null;
                        }

                        $membership = DB::table('game_collection_game')
                            ->where('game_collection_id', $collection->id)
                            ->where('game_id', $baseId)
                            ->lockForUpdate()
                            ->first(['game_id']);

                        if ($membership === null) {
                            return null;
                        }

                        $current = Expansion::query()
                            ->lockForUpdate()
                            ->find($existingExpansion->id);

                        if ($current === null || ! $current->is_active || (int) $current->game_id !== $baseId || (int) $current->bgg_id !== $bggId) {
                            return null;
                        }

                        // Al entrar en una colección deja de ser informativa.
                        if ($current->is_informational) {
                            $current->forceFill(['is_informational' => false])->save();
                        }

                        $changes = $collection->expansions()
                            ->syncWithoutDetaching([$current->id]);

                        return [
                            'expansion' => $current,
                            'attached' => $changes['attached'] !== [],
                        ];
                    }, 3);

                    if ($saved === null) {
                        $result['pending'][] = [
                            'bgg_id' => $bggId,
                            'name' => $item['name'],
                            'reason' => 'La expansión o su juego base cambió o se desactivó durante la importación.',
                        ];

                        continue;
                    }

                    if ($saved['attached']) {
                        $current = $saved['expansion'];
                        $result['associated'][] = [
                            'id' => $current->id,
                            'bgg_id' => $bggId,
                            'name' => $current->name,
                            'game_id' => $current->game_id,
                            'reused' => true,
                        ];
                    }
                }

                $result['existing'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                ];

                continue;
            }

            if (isset($unfetched[$bggId])) {
                $result['pending'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                    'reason' => 'No ha dado tiempo a consultarla en esta sincronización; se revisará en la siguiente.',
                ];
                $result['stopped'] = 'time';
                $result['unchecked'] = ($result['unchecked'] ?? 0) + 1;

                continue;
            }

            if (! isset($details[$bggId])) {
                $result['pending'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                    'reason' => 'BGG no devolvió detalles.',
                ];

                continue;
            }

            $detail = $details[$bggId];

            // Elegir únicamente juegos base que son propios
            // y que están registrados en esta colección.
            $matchingBases = [];
            $hasInactiveBase = false;

            foreach ($detail['parent_bgg_ids'] as $parentId) {
                if (isset($localBases[$parentId])) {
                    $matchingBases[$parentId] = $localBases[$parentId];
                } elseif (isset($inactiveBases[$parentId])) {
                    $hasInactiveBase = true;
                }
            }

            if (count($matchingBases) !== 1) {
                $result['pending'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                    'reason' => match (true) {
                        $matchingBases !== [] => 'Hay varios juegos base posibles.',
                        $hasInactiveBase => self::INACTIVE_BASE,
                        default => 'No se encontró un juego base propio.',
                    },
                    'possible_bases' => array_keys($matchingBases),
                ];

                continue;
            }

            $parentId = array_key_first($matchingBases);
            $parent = $matchingBases[$parentId];

            $name = trim(
                $detail['name'] ?: $item['name']
            );

            $entry = [
                'bgg_id' => $bggId,
                'name' => $name,
                'game_id' => $parent['id'],
                'base_game' => $parent['name'],
            ];

            if ($dryRun) {
                $result['ready'][] = $entry;

                continue;
            }

            try {
                $saved = DB::transaction(function () use (
                    $collection,
                    $bggId,
                    $parent,
                    $parentId,
                    $name,
                    $detail
                ) {
                    // El identificador BGG del juego base tambien puede haber cambiado.
                    $base = DB::table('games')->where('id', $parent['id'])
                        ->lockForUpdate()->first(['bgg_id', 'is_active']);

                    if ($base === null || ! $base->is_active || (int) $base->bgg_id !== $parentId) {
                        return null;
                    }

                    // Comprobar que el juego base sigue en la colección.
                    $membership = DB::table('game_collection_game')
                        ->where('game_collection_id', $collection->id)
                        ->where('game_id', $parent['id'])
                        ->lockForUpdate()
                        ->first(['game_id']);

                    if ($membership === null) {
                        return null;
                    }

                    // No sobrescribir expansiones existentes.
                    $expansion = Expansion::firstOrCreate(
                        ['bgg_id' => $bggId],
                        [
                            'game_id' => $parent['id'],
                            'name' => $name,
                            'image_url' => $detail['image_url'],
                            'bgg_url' => "https://boardgamegeek.com/boardgameexpansion/{$bggId}",
                            'is_active' => true,
                            'is_informational' => false,
                        ]
                    );

                    $created = $expansion->wasRecentlyCreated;

                    // firstOrCreate puede devolver una ficha creada
                    // por otro proceso durante esta importación.
                    $expansion = Expansion::query()
                        ->lockForUpdate()
                        ->findOrFail($expansion->id);

                    if ((int) $expansion->game_id !== (int) $parent['id'] || (int) $expansion->bgg_id !== $bggId) {
                        return null;
                    }

                    // Al entrar en una colección deja de ser informativa: si
                    // después se retira, no debe volver a verse en los catálogos.
                    if ($expansion->is_informational) {
                        $expansion->forceFill(['is_informational' => false])->save();
                    }

                    $changes = $collection->expansions()
                        ->syncWithoutDetaching([$expansion->id]);

                    return [
                        'expansion' => $expansion,
                        'created' => $created,
                        'attached' => $changes['attached'] !== [],
                    ];
                }, 3);

                if ($saved === null) {
                    $result['pending'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                        'reason' => 'El juego base se desactivó o ya no coincide con esta colección.',
                    ];

                    continue;
                }

                $expansion = $saved['expansion'];

                if ($saved['created']) {
                    $result['imported'][] = [
                        ...$entry,
                        'id' => $expansion->id,
                    ];
                } else {
                    $result['existing'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                    ];

                    if ($saved['attached']) {
                        $result['associated'][] = [
                            'id' => $expansion->id,
                            'bgg_id' => $bggId,
                            'name' => $expansion->name,
                            'game_id' => $expansion->game_id,
                            'reused' => true,
                        ];
                    }
                }
            } catch (Throwable $e) {
                $result['errors'][] = [
                    ...$entry,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $result;
    }

    /** Pausa entre consultas de detalles a BGG. */
    public const PAUSE_SECONDS = 5;

    /** Tiempo máximo previsible de una consulta de detalles, con margen. */
    public const SECONDS_PER_REQUEST = 70;

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $unfetched  Identificadores que no dio tiempo a consultar.
     * @return array<int, array{name: string, image_url: string|null, parent_bgg_ids: list<int>}>
     */
    private function fetchDetails(array $ids, ?int $stopAt = null, array &$unfetched = []): array
    {
        $token = (string) config('services.bgg.token');

        if ($token === '') {
            throw new RuntimeException(
                'No hay token de BGG configurado.'
            );
        }

        $details = [];
        $cooldown = app(BggRequestCooldown::class);

        $chunks = array_chunk($ids, 20);

        foreach ($chunks as $index => $chunk) {
            $pause = $index > 0 ? self::PAUSE_SECONDS : 0;

            // Sin tiempo para otra consulta: el resto queda para la siguiente.
            if ($stopAt !== null && now()->getTimestamp() + $pause + self::SECONDS_PER_REQUEST > $stopAt) {
                $unfetched = array_merge(...array_slice($chunks, $index));
                break;
            }

            if ($pause > 0) {
                Sleep::sleep($pause);
            }

            $cooldown->ensureAvailable();
            $response = Http::withToken($token)
                ->accept('application/xml')
                ->timeout(60)
                ->get(
                    'https://boardgamegeek.com/xmlapi2/thing',
                    ['id' => implode(',', $chunk)]
                );
            $cooldown->observe($response);

            BggResponse::ensureReady($response, 'Error al consultar expansiones BGG.');

            $previous = libxml_use_internal_errors(true);

            try {
                $xml = simplexml_load_string(
                    $response->body(),
                    SimpleXMLElement::class,
                    LIBXML_NONET
                );

                if ($xml === false || $xml->getName() !== 'items') {
                    throw new RuntimeException(
                        'BGG no devolvió un XML válido.'
                    );
                }

                foreach ($xml->item as $item) {
                    $id = (int) $item['id'];

                    if ($id <= 0) {
                        continue;
                    }

                    $name = '';

                    foreach ($item->name as $nameElement) {
                        if (
                            (string) $nameElement['type'] === 'primary'
                        ) {
                            $name = (string) $nameElement['value'];
                            break;
                        }
                    }

                    $parents = [];

                    foreach ($item->link as $link) {
                        if (
                            (string) $link['type']
                            !== 'boardgameexpansion'
                        ) {
                            continue;
                        }

                        if (
                            (string) $link['inbound'] !== 'true'
                        ) {
                            continue;
                        }

                        $parentId = (int) $link['id'];

                        if ($parentId > 0) {
                            $parents[$parentId] = $parentId;
                        }
                    }

                    $details[$id] = [
                        'name' => $name,
                        'image_url' => trim((string) $item->image) ?: null,
                        'parent_bgg_ids' => array_values($parents),
                    ];
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }

        return $details;
    }
}
