<?php

namespace App\Services;

use App\Support\BggDiscoveryData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

class BggDiscoveryIndex
{
    public const RANK_LIMIT = 5000;

    /**
     * No se extrae ningún archivo del ZIP al sistema de archivos. Solo se lee
     * el CSV oficial, con un límite del tamaño descomprimido.
     */
    public function import(string $path, string $extension): int
    {
        $zip = null;
        $stream = false;
        try {
            if ($extension === 'zip') {
                if (! class_exists(ZipArchive::class)) {
                    throw new RuntimeException('Descomprime el ZIP y selecciona el archivo CSV.');
                }

                $zip = new ZipArchive;
                if ($zip->open($path) !== true) {
                    $zip = null;
                    throw new RuntimeException('No se puede abrir el ZIP de BGG.');
                }

                $csv = null;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->statIndex($i);
                    if ($entry !== false && str_ends_with(strtolower($entry['name']), '.csv')) {
                        if ($csv !== null || $entry['size'] > 64 * 1024 * 1024) {
                            throw new RuntimeException('El ZIP debe contener un único CSV de hasta 64 MB.');
                        }
                        $csv = $entry['name'];
                    }
                }
                $stream = $csv !== null ? $zip->getStream($csv) : false;
            } elseif ($extension === 'csv') {
                $stream = fopen($path, 'rb');
            }

            if ($stream === false) {
                throw new RuntimeException('Selecciona el CSV o el ZIP oficial de BGG.');
            }

            $rows = $this->readCsv($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            $zip?->close();
        }

        return Cache::lock('bgg-discovery-index', 120)->block(10, function () use ($rows) {
            $now = now();
            DB::transaction(function () use ($rows, $now) {
                // El CSV nuevo es el ranking completo: quien ya no aparece pierde su
                // puesto (la ficha se conserva por si está en futuras compras).
                DB::table('bgg_discovery_games')->whereNotNull('rank')->update(['rank' => null]);

                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table('bgg_discovery_games')->upsert(
                        array_map(fn (array $row) => [...$row, 'created_at' => $now, 'updated_at' => $now], $chunk),
                        ['bgg_id'],
                        ['name', 'year', 'rank', 'rating', 'ratings_count', 'updated_at'],
                    );
                }
            });

            return count($rows);
        });
    }

    /**
     * @param  resource  $stream
     * @return list<array{bgg_id: int, name: string, year: int|null, rank: int, rating: float|null, ratings_count: int|null}>
     */
    public function readCsv($stream): array
    {
        $header = fgetcsv($stream, 65536, ',', '"', '');
        if ($header === false) {
            throw new RuntimeException('El archivo está vacío.');
        }

        $columns = array_map(fn (?string $value) => trim((string) $value, "\xEF\xBB\xBF \t\r\n"), $header);
        foreach (['id', 'name', 'yearpublished', 'rank', 'average', 'usersrated'] as $required) {
            if (! in_array($required, $columns, true)) {
                throw new RuntimeException('El CSV no tiene las columnas del índice oficial de BGG.');
            }
        }

        $rows = [];
        $lines = 0;
        while (($values = fgetcsv($stream, 65536, ',', '"', '')) !== false) {
            if (++$lines > 500000) {
                throw new RuntimeException('El CSV supera el tamaño admitido.');
            }

            if (count($values) !== count($columns)) {
                continue;
            }

            $row = array_combine($columns, $values);
            $rank = BggDiscoveryData::integer((string) $row['rank'], 1, self::RANK_LIMIT);
            $id = BggDiscoveryData::integer((string) $row['id'], 1);
            $name = trim((string) $row['name']);
            if ($rank === null || $id === null || $name === '' || ! mb_check_encoding($name, 'UTF-8')
                || in_array(strtolower((string) ($row['is_expansion'] ?? '')), ['1', 'true'], true)) {
                continue;
            }

            $rows[$id] = [
                'bgg_id' => $id,
                'name' => mb_substr($name, 0, 255),
                'year' => BggDiscoveryData::integer((string) $row['yearpublished'], -5000, 3000),
                'rank' => $rank,
                'rating' => BggDiscoveryData::rating((string) $row['average']),
                'ratings_count' => BggDiscoveryData::integer((string) $row['usersrated'], 0),
            ];

            if (count($rows) > self::RANK_LIMIT) {
                throw new RuntimeException('El CSV contiene demasiados juegos con rango dentro del índice.');
            }
        }

        if ($rows === []) {
            throw new RuntimeException('No hay juegos clasificados en los primeros 5.000 puestos del CSV.');
        }

        return array_values($rows);
    }

    /** Carga un lote pequeño y reprograma los datos ausentes sin borrar nada. */
    public function refresh(BggService $bgg): int
    {
        return Cache::lock('bgg-discovery-index', 120)->get(function () use ($bgg) {
            $ids = DB::table('bgg_discovery_games')
                ->where(fn ($query) => $query->whereNull('refresh_after')->orWhere('refresh_after', '<=', now()))
                ->orderByRaw('CASE WHEN details_at IS NULL THEN 0 ELSE 1 END')
                ->orderByRaw('CASE WHEN bgg_discovery_games.rank IS NULL THEN 1 ELSE 0 END')
                ->orderBy('rank')
                ->orderBy('bgg_id')
                ->limit(20)
                ->pluck('bgg_id')->map(fn ($id) => (int) $id)->all();

            if ($ids === []) {
                return 0;
            }

            $data = $bgg->discoveryDetails(array_values($ids));
            $this->persist($data);

            // Una ficha que BGG no devuelve se intenta más tarde, sin atascar la cola.
            DB::table('bgg_discovery_games')->whereIn('bgg_id', array_diff($ids, array_keys($data)))
                ->update(['refresh_after' => now()->addDay()]);

            return count($data);
        }) ?: 0;
    }

    public function add(BggService $bgg, int $id): bool
    {
        return Cache::lock('bgg-discovery-index', 120)->block(2, function () use ($bgg, $id) {
            $data = $bgg->discoveryDetails([$id]);
            $this->persist($data);

            return isset($data[$id]);
        });
    }

    /**
     * @param  array<int, array{game: array<string, int|float|string|null>, votes: list<array{players: int, best_votes: int, recommended_votes: int, not_recommended_votes: int}>}>  $data
     */
    private function persist(array $data): void
    {
        DB::transaction(function () use ($data) {
            foreach ($data as $id => $entry) {
                $now = now();
                DB::table('bgg_discovery_games')->upsert([
                    [...$entry['game'], 'bgg_id' => $id, 'details_at' => $now, 'refresh_after' => $now->copy()->addDays(90), 'created_at' => $now, 'updated_at' => $now],
                ], ['bgg_id'], [...array_keys($entry['game']), 'details_at', 'refresh_after', 'updated_at']);

                DB::table('bgg_discovery_votes')->where('bgg_id', $id)->delete();
                if ($entry['votes'] !== []) {
                    DB::table('bgg_discovery_votes')->insert(array_map(fn (array $vote) => ['bgg_id' => $id, ...$vote], $entry['votes']));
                }
            }
        });
    }
}
