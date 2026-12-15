<?php

namespace App\Services;

use App\Exceptions\BggServiceUnavailable;
use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Models\GameCollection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class BggCollectionImporter
{
    /** Pausa entre juegos para no saturar a BGG. */
    public const PAUSE_SECONDS = 3;

    /**
     * Tiempo máximo previsible de un juego: la consulta a BGG (hasta 20 s)
     * y su guardado, con margen.
     */
    public const SECONDS_PER_GAME = 30;

    public function __construct(
        private BggCollectionService $collections,
        private BggService $bgg
    ) {}

    /**
     * @param  array{games: list<array{bgg_id: int, name: string, ...}>, ...}|null  $preview
     * @return array{
     *     existing: int,
     *     associated?: list<array{id: int, bgg_id: int, name: string, reused: true}>,
     *     inactive?: list<array{id: int, bgg_id: int, name: string, reason: string}>,
     *     imported: list<array{id: int, bgg_id: int, name: string}>,
     *     errors: list<array{bgg_id: int, name: string, error: string, invalid_player_range?: true, service?: true}>,
     *     remaining_before_import: int,
     *     stopped?: 'time'|'service'
     * }
     *
     * Con $stopAt (marca de tiempo), el lote se detiene antes de empezar un
     * juego que podría no terminar a tiempo: 'stopped' => 'time'. Un error
     * que afecta a todo BGG (límite, token, servidor caído) también lo
     * detiene: 'stopped' => 'service'.
     */
    public function importGames(
        GameCollection $collection,
        int $limit = 5,
        ?array $preview = null,
        ?int $stopAt = null
    ): array {
        if ($limit < 1 || $limit > 20) {
            throw new InvalidArgumentException(
                'El lote debe contener entre 1 y 20 juegos.'
            );
        }

        $username = trim((string) $collection->bgg_username);

        if ($username === '') {
            throw new RuntimeException(
                'La colección no está vinculada a BGG.'
            );
        }

        // Consultar únicamente los juegos que el usuario posee.
        $preview ??= $this->collections->preview($username);
        $ownedGames = $preview['games'];

        // Asociar los juegos ya existentes sin modificar sus fichas.
        $ownedBggIds = array_column($ownedGames, 'bgg_id');

        $knownGames = Game::query()
            ->whereIn('bgg_id', $ownedBggIds)
            ->get(['id', 'bgg_id', 'name', 'is_active']);

        // Una ficha desactivada conserva su estado: no se asocia, no se
        // reactiva ni se importa de nuevo. Se informa para revisarla.
        [$existingGames, $inactiveGames] = $knownGames->partition(fn (Game $game) => $game->is_active);

        $existingIds = $existingGames->pluck('id')->all();

        $existingBggIds = array_fill_keys(
            $knownGames->pluck('bgg_id')->map(
                fn ($id) => (int) $id
            )->all(),
            true
        );

        $changes = $collection->games()->syncWithoutDetaching($existingIds);
        $attachedIds = array_fill_keys($changes['attached'], true);
        $associated = [];

        foreach ($existingGames as $game) {
            if (isset($attachedIds[$game->id])) {
                $associated[] = [
                    'id' => $game->id,
                    'bgg_id' => (int) $game->bgg_id,
                    'name' => $game->name,
                    'reused' => true,
                ];
            }
        }

        // Consultar la base de datos en cada lote:
        // la fotografia BGG puede seguir siendo la misma.
        $newGames = array_values(array_filter(
            $ownedGames,
            fn (array $item) => ! isset($existingBggIds[(int) $item['bgg_id']])
        ));

        $batch = array_slice($newGames, 0, $limit);

        $result = [
            'existing' => count($existingIds),
            'associated' => $associated,
            'inactive' => array_values(array_map(fn (Game $game) => [
                'id' => $game->id,
                'bgg_id' => (int) $game->bgg_id,
                'name' => $game->name,
                'reason' => 'La ficha está desactivada en la aplicación: no se ha añadido ni reactivado.',
            ], $inactiveGames->all())),
            'imported' => [],
            'errors' => [],
            'remaining_before_import' => count($newGames),
        ];

        foreach ($batch as $index => $item) {
            $bggId = (int) $item['bgg_id'];

            // No empezar un juego que podría no terminar antes del límite.
            $pause = $index > 0 ? self::PAUSE_SECONDS : 0;
            if ($stopAt !== null && now()->getTimestamp() + $pause + self::SECONDS_PER_GAME > $stopAt) {
                $result['stopped'] = 'time';
                break;
            }

            // Evitar demasiadas peticiones seguidas a BGG.
            if ($pause > 0) {
                Sleep::for($pause)->seconds();
            }

            try {
                $details = $this->bgg->game($bggId);

                if ((int) ($details['bgg_id'] ?? 0) !== $bggId) {
                    throw new RuntimeException(
                        'BGG no ha devuelto los datos esperados.'
                    );
                }

                $description = strip_tags(
                    html_entity_decode(
                        (string) ($details['description'] ?? ''),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    )
                );

                $description = trim(
                    preg_replace('/\s+/u', ' ', $description) ?? ''
                );

                $name = trim(
                    (string) ($details['name'] ?? $item['name'])
                );

                if ($name === '') {
                    throw new RuntimeException(
                        'El juego no tiene nombre.'
                    );
                }

                $minPlayers = filter_var($details['min_players'] ?? null, FILTER_VALIDATE_INT);
                $maxPlayers = filter_var($details['max_players'] ?? null, FILTER_VALIDATE_INT);

                if ($minPlayers === false || $maxPlayers === false || $minPlayers < 1 || $maxPlayers < $minPlayers || $maxPlayers > 255) {
                    $result['errors'][] = [
                        'bgg_id' => $bggId,
                        'name' => $item['name'],
                        'error' => 'BGG no ha devuelto un rango válido de jugadores.',
                        'invalid_player_range' => true,
                    ];

                    continue;
                }

                $playtime = BggGameNumbers::playtimeRange(
                    $details['min_playtime'] ?? null,
                    $details['max_playtime'] ?? null
                );
                $complexity = BggGameNumbers::complexity($details['complexity'] ?? null);

                $game = DB::transaction(function () use (
                    $collection,
                    $bggId,
                    $details,
                    $minPlayers,
                    $maxPlayers,
                    $playtime,
                    $complexity,
                    $name,
                    $description
                ) {
                    // Nunca sobrescribir fichas ya existentes.
                    $game = Game::query()->firstOrCreate(
                        ['bgg_id' => $bggId],
                        [
                            'name' => $name,
                            'image_url' => $details['image_url'] ?? null,
                            'min_players' => $minPlayers,
                            'max_players' => $maxPlayers,
                            'min_playtime' => $playtime['min_playtime'],
                            'max_playtime' => $playtime['max_playtime'],
                            'complexity' => $complexity,
                            'game_modes' => [],
                            'short_description' => $description !== ''
                              ? Str::limit($description, 240)
                              : null,
                            'description_source' => 'bgg',
                            'bgg_url' => $details['bgg_url']
                              ?? "https://boardgamegeek.com/boardgame/{$bggId}",
                            'is_active' => true,
                        ]
                    );

                    if (
                        $game->wasRecentlyCreated
                        && trim($description) !== ''
                    ) {
                        GenerateGameDescription::dispatch(
                            $game->id,
                            (int) $game->bgg_id,
                            $description,
                            (int) $collection->created_by
                        )
                            ->onQueue('descriptions')
                            ->afterCommit();
                    }

                    $collection->games()->syncWithoutDetaching([
                        $game->id,
                    ]);

                    // Guardar los jugadores ideales indicados por BGG.
                    // Solo para juegos recién creados: nunca sobrescribimos
                    // las preferencias configuradas manualmente.
                    if ($game->wasRecentlyCreated) {
                        $idealCounts = BggGameNumbers::idealPlayerCounts(
                            $details['suggested_ideal_player_counts'] ?? [],
                            $minPlayers,
                            $maxPlayers
                        );

                        foreach ($idealCounts as $count) {
                            $game->idealPlayerCounts()->create([
                                'player_count' => $count,
                            ]);
                        }
                    }

                    return $game;
                });

                $result['imported'][] = [
                    'id' => $game->id,
                    'bgg_id' => $bggId,
                    'name' => $game->name,
                ];
            } catch (BggServiceUnavailable|ConnectionException $exception) {
                // Afecta a todo BGG: el resto del lote fallaría igual.
                $result['errors'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                    'error' => $exception->getMessage(),
                    'service' => true,
                ];
                $result['stopped'] = 'service';
                break;
            } catch (Throwable $exception) {
                $result['errors'][] = [
                    'bgg_id' => $bggId,
                    'name' => $item['name'],
                    'error' => $exception->getMessage(),
                ];
            }
        }

        return $result;
    }
}
