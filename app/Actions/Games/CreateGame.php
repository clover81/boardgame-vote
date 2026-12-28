<?php

namespace App\Actions\Games;

use App\Actions\Collections\FirstCollection;
use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Services\BggGameNumbers;
use App\Services\BggService;
use App\Services\GameCollectionMembershipService;
use App\Support\BggGameLink;
use App\Support\GameAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Añade un juego a las colecciones del usuario. Si la ficha ya estaba
 * importada desde BGG la reutiliza; si tenía una ficha manual con el mismo
 * nombre la vincula; si no, crea una nueva.
 */
final class CreateGame
{
    public const EXISTING = 'existing';

    public const LINKED = 'linked';

    public const CREATED = 'created';

    public function __construct(private readonly BggService $bggService) {}

    /**
     * @param  array<string, mixed>  $validated
     * @param  Collection<int, int>  $ownedCollectionIds
     * @param  bool  $firstCollection  El formulario avisó de que se creará «Mi colección».
     * @return array{game: Game, outcome: self::EXISTING|self::LINKED|self::CREATED}
     *
     * @throws ValidationException
     */
    public function handle(int $userId, array $validated, Collection $ownedCollectionIds, bool $firstCollection = false): array
    {
        // Se resuelve dentro de cada transacción, junto al juego.
        $collectionIds = fn (): array => $firstCollection && $ownedCollectionIds->isEmpty()
            ? [FirstCollection::resolve($userId)]
            : $ownedCollectionIds->all();

        $bggId = BggGameLink::check(
            isset($validated['bgg_id']) ? (int) $validated['bgg_id'] : null,
            $validated['bgg_url'] ?? null,
        );

        /*
        |--------------------------------------------------------------------------
        | Evitar duplicados al importar desde BGG
        |--------------------------------------------------------------------------
        |
        | Primero buscamos por bgg_id. Después, por el nombre exacto de un
        | juego sin bgg_id perteneciente a las colecciones del usuario.
        |
        */

        if (! $bggId && ! empty($validated['bgg_expansion_ids'])) {
            throw ValidationException::withMessages([
                'bgg_expansion_ids' => 'Indica el juego base de BGG antes de elegir expansiones.',
            ]);
        }

        $selectedBggExpansions = [];

        if ($bggId && ! empty($validated['bgg_expansion_ids'])) {
            try {
                $available = collect($this->bggService->expansionsForGame($bggId))->keyBy('bgg_id');
            } catch (RuntimeException $exception) {
                report($exception);

                throw ValidationException::withMessages([
                    'bgg_expansion_ids' => 'No se han podido consultar las expansiones en BoardGameGeek.',
                ]);
            }

            foreach ($validated['bgg_expansion_ids'] as $id) {
                $expansion = $available->get((int) $id);
                if ($expansion === null) {
                    throw ValidationException::withMessages([
                        'bgg_expansion_ids' => 'Una de las expansiones seleccionadas no pertenece a este juego en BoardGameGeek.',
                    ]);
                }
                $selectedBggExpansions[] = $expansion;
            }
        }

        if ($bggId) {
            $existingBggGame = Game::query()
                ->where('bgg_id', $bggId)
                ->first();

            if ($existingBggGame) {
                DB::transaction(function () use ($existingBggGame, $bggId, $collectionIds, $userId, $selectedBggExpansions) {
                    $game = Game::query()->where('bgg_id', $bggId)->lockForUpdate()->findOrFail($existingBggGame->id);
                    $game->ensureActiveForCollections();
                    if ($selectedBggExpansions !== []) {
                        if (! GameAccess::userHasGame($userId, $game->id) || GameCollectionMembershipService::hasForeignGameReferences($game, $userId)) {
                            throw ValidationException::withMessages([
                                'bgg_expansion_ids' => 'Esta ficha ya existe y no puedes modificar sus expansiones. Desmarca la selección para añadir solo el juego.',
                            ]);
                        }
                        self::saveBggExpansions($game, $selectedBggExpansions);
                    }
                    GameCollectionMembershipService::apply($game, $userId, $collectionIds());
                });

                return ['game' => $existingBggGame, 'outcome' => self::EXISTING];
            }

            $legacyGame = Game::query()
                ->whereNull('bgg_id')
                ->where('name', trim($validated['name']))
                ->whereExists(function ($query) use ($userId) {
                    $query->select(DB::raw(1))
                        ->from('game_collection_game as gcg')
                        ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                        ->whereColumn('gcg.game_id', 'games.id')
                        ->where('gc.created_by', $userId);
                })
                ->first();

            if ($legacyGame) {
                DB::transaction(function () use (
                    $legacyGame,
                    $selectedBggExpansions,
                    $userId,
                    $validated,
                    $bggId,
                    $collectionIds
                ) {
                    $legacyGame = Game::query()->whereNull('bgg_id')
                        ->where('name', trim($validated['name']))
                        ->lockForUpdate()->findOrFail($legacyGame->id);
                    abort_unless(GameAccess::userHasGame($userId, $legacyGame->id), 403);
                    if (GameCollectionMembershipService::hasForeignGameReferences($legacyGame, $userId)) {
                        throw ValidationException::withMessages([
                            'bgg_id' => 'Este juego está compartido con otra cuenta. No se puede modificar su vinculación BGG.',
                        ]);
                    }
                    $legacyGame->ensureActiveForCollections();
                    $previousId = BggGameLink::gameIdFromUrl($legacyGame->bgg_url);
                    if ($previousId !== null && $previousId !== $bggId) {
                        throw ValidationException::withMessages([
                            'bgg_url' => 'La ficha manual tiene un enlace a otro juego de BGG. Revisa esa ficha antes de vincularla.',
                        ]);
                    }
                    $legacyGame->bgg_id = $bggId;

                    // Rellenamos huecos sin sustituir datos introducidos manualmente.
                    foreach (['image_url', 'bgg_url'] as $field) {
                        if (! $legacyGame->{$field} && ! empty($validated[$field])) {
                            $legacyGame->{$field} = $validated[$field];
                        }
                    }

                    foreach (['min_players', 'max_players', 'complexity'] as $field) {
                        if ($legacyGame->{$field} === null) {
                            $legacyGame->{$field} = $validated[$field] ?? null;
                        }
                    }

                    $legacyGame->fill(BggGameNumbers::mergePlaytime(
                        $legacyGame->min_playtime,
                        $legacyGame->max_playtime,
                        $validated['min_playtime'] ?? null,
                        $validated['max_playtime'] ?? null
                    ));

                    $legacyGame->save();
                    self::saveBggExpansions($legacyGame, $selectedBggExpansions);

                    GameCollectionMembershipService::apply($legacyGame, $userId, $collectionIds());
                });

                return ['game' => $legacyGame, 'outcome' => self::LINKED];
            }
        }

        // Reutilizar exclusivamente los datos BGG ya consultados.
        // No hacemos otra petición externa durante el guardado.
        $bggDescription = null;

        if (
            $bggId &&
            trim((string) ($validated['short_description'] ?? '')) === ''
        ) {
            $cached = Cache::get("bgg-game-v2-{$bggId}");

            if (
                is_array($cached) &&
                (int) ($cached['bgg_id'] ?? 0) === $bggId
            ) {
                $description = strip_tags(
                    html_entity_decode(
                        (string) ($cached['description'] ?? ''),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    )
                );

                $description = trim(
                    preg_replace('/\s+/u', ' ', $description) ?? ''
                );

                if ($description !== '') {
                    $bggDescription = $description;
                }
            }
        }

        $game = DB::transaction(function () use (
            $validated,
            $collectionIds,
            $selectedBggExpansions,
            $bggDescription,
            $bggId,
            $userId
        ) {
            $game = Game::create([
                'bgg_id' => $bggId,
                'name' => $validated['name'],
                'image_url' => $validated['image_url'] ?? null,
                'min_players' => $validated['min_players'],
                'max_players' => $validated['max_players'],
                'min_playtime' => $validated['min_playtime'] ?? null,
                'max_playtime' => $validated['max_playtime'] ?? null,
                'complexity' => $validated['complexity'] ?? null,
                'game_mode' => $validated['game_modes'][0] ?? null,
                'game_modes' => $validated['game_modes'],
                'short_description' => $bggDescription !== null
                    ? Str::limit($bggDescription, 240)
                    : ($validated['short_description'] ?? null),
                'description_source' => $bggDescription !== null
                    ? 'bgg'
                    : (
                        trim((string) ($validated['short_description'] ?? '')) !== ''
                            ? 'manual'
                            : null
                    ),
                'additional_information' => $validated['additional_information'] ?? null,
                'bgg_url' => $validated['bgg_url'] ?? null,
                'youtube_url' => $validated['youtube_url'] ?? null,
                'is_active' => true,
            ]);

            GameCollectionMembershipService::apply($game, $userId, $collectionIds());

            self::saveBggExpansions($game, $selectedBggExpansions);

            // Preparar la IA solo para el texto original de BGG.
            if ($bggDescription !== null) {
                GenerateGameDescription::dispatch(
                    $game->id,
                    $bggId,
                    $bggDescription,
                    $userId
                )
                    ->onQueue('descriptions')
                    ->afterCommit();
            }

            foreach ($validated['ideal_player_counts'] ?? [] as $playerCount) {
                $game->idealPlayerCounts()->create([
                    'player_count' => (int) $playerCount,
                ]);
            }

            return $game;
        });

        return ['game' => $game, 'outcome' => self::CREATED];
    }

    /**
     * Solo se crean fichas informativas. Nunca reasignar una expansión de
     * otro juego ni sobrescribir una ficha manual con el mismo nombre.
     *
     * @param  array<int, array{bgg_id: int, name: string, bgg_url?: string|null, image_url?: string|null}>  $selected
     */
    private static function saveBggExpansions(Game $game, array $selected): void
    {
        foreach ($selected as $expansion) {
            try {
                $saved = $game->expansions()->firstOrCreate(
                    ['bgg_id' => $expansion['bgg_id']],
                    [
                        'name' => $expansion['name'],
                        'bgg_url' => $expansion['bgg_url'] ?? null,
                        'image_url' => $expansion['image_url'] ?? null,
                        'is_active' => true,
                    ]
                );
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'bgg_expansion_ids' => 'Hay una expansión con el mismo nombre o identificador BGG. Revisa la selección antes de guardar.',
                ]);
            }

            if (! $saved->is_active) {
                throw ValidationException::withMessages([
                    'bgg_expansion_ids' => 'Una de las expansiones seleccionadas está desactivada.',
                ]);
            }
        }
    }
}
