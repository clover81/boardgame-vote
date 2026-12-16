<?php

namespace App\Http\Controllers;

use App\Models\Expansion;
use App\Models\Game;
use App\Services\BggGameNumbers;
use App\Services\BggService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BggController extends Controller
{
    public function search(
        Request $request,
        BggService $bgg
    ): JsonResponse {
        $validated = $request->validate([
            'q' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],
        ]);

        try {
            $results = $bgg->search(
                $validated['q']
            );

            return response()->json([
                'results' => $results,
            ]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'No se ha podido consultar BoardGameGeek.',
            ], 502);
        }
    }

    public function expansions(
        Request $request,
        Game $game,
        BggService $bgg
    ): JsonResponse {
        $userId = (int) $request->user()->id;

        $belongsToUser = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $game->id)
            ->where('gc.created_by', $userId)
            ->exists();

        abort_unless($belongsToUser, 403);

        if (! $game->bgg_id) {
            return response()->json([
                'message' => 'El juego no está vinculado a BGG.',
            ], 422);
        }

        try {
            $expansions = $bgg->expansionsForGame($game->bgg_id);

            /*
             * Indicamos cuáles ya tenemos guardadas para este juego.
             */
            $importedIds = $game
                ->expansions()
                ->whereNotNull('bgg_id')
                ->pluck('bgg_id')
                ->map(fn ($id) => (int) $id);

            $expansions = collect($expansions)
                ->map(function (array $expansion) use ($importedIds) {
                    $expansion['already_imported'] = $importedIds->contains($expansion['bgg_id']);

                    return $expansion;
                })
                ->values();

            return response()->json([
                'expansions' => $expansions,
            ]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'No se han podido consultar las expansiones en BoardGameGeek.',
            ], 502);
        }
    }

    public function importExpansion(
        Request $request,
        Game $game,
        int $bggId,
        BggService $bgg
    ): RedirectResponse {
        $this->authorizeUserGame($request, $game);
        $this->authorizeUnsharedGame($request, $game);

        $baseId = $game->bgg_id;
        if (! $baseId) {
            return back()->withErrors([
                'bgg_expansion' => 'El juego base no está vinculado con BGG.',
            ]);
        }

        try {
            $data = collect($bgg->expansionsForGame($baseId))->firstWhere('bgg_id', $bggId);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'bgg_expansion' => 'No se ha podido importar la expansión desde BoardGameGeek.',
            ]);
        }

        if (! $data || ! Expansion::matchesBggUrl($data['bgg_url'], $bggId)) {
            return back()->withErrors([
                'bgg_expansion' => 'BoardGameGeek no reconoce esta expansión para este juego.',
            ]);
        }

        try {
            return DB::transaction(function () use ($request, $game, $baseId, $bggId, $data) {
                // La consulta externa puede haber tardado. Revisar de nuevo la ficha y los permisos.
                $base = Game::query()->lockForUpdate()->findOrFail($game->id);
                $this->authorizeUserGame($request, $base);
                $this->authorizeUnsharedGame($request, $base);

                if ($base->bgg_id !== $baseId) {
                    return back()->withErrors([
                        'bgg_expansion' => 'Ha cambiado el juego vinculado a BGG. Vuelve a consultar las expansiones.',
                    ]);
                }

                $expansion = Expansion::query()->where('bgg_id', $bggId)->lockForUpdate()->first();
                if ($expansion && $expansion->game_id !== $base->id) {
                    return back()->withErrors([
                        'bgg_expansion' => 'Esta expansión ya está asociada a otro juego.',
                    ]);
                }

                if (! $expansion) {
                    $expansion = $base->expansions()->where('name', $data['name'])->lockForUpdate()->first();
                    if ($expansion && ($expansion->bgg_id !== null || $expansion->name !== $data['name'])) {
                        return back()->withErrors([
                            'bgg_expansion' => 'Ya hay una expansión con ese nombre. Revisa su vinculación con BGG.',
                        ]);
                    }
                }

                if ($expansion) {
                    // Conservar los enlaces personales antiguos que no son fichas de BGG.
                    $url = $expansion->bgg_url;
                    if ($url && in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), ['boardgamegeek.com', 'www.boardgamegeek.com'], true)
                        && ! Expansion::matchesBggUrl($url, $bggId)) {
                        return back()->withErrors([
                            'bgg_expansion' => 'La expansión tiene otro enlace de BGG. Revisa su ficha antes de importarla.',
                        ]);
                    }

                    $expansion->bgg_id = $bggId;
                    $expansion->image_url = $expansion->image_url ?: $data['image_url'];
                    $expansion->bgg_url = $url ?: $data['bgg_url'];
                    $expansion->is_active = true;
                    $expansion->save();

                    return back()->with('success', 'La expansión existente se ha vinculado con BoardGameGeek.');
                }

                $base->expansions()->create([
                    'bgg_id' => $bggId,
                    'name' => $data['name'],
                    'image_url' => $data['image_url'],
                    'bgg_url' => $data['bgg_url'],
                    'is_active' => true,
                ]);

                return back()->with('success', 'Expansión importada desde BoardGameGeek.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors([
                'bgg_expansion' => 'Ya existe una expansión con ese nombre o identificador. Recarga la ficha.',
            ]);
        }
    }

    public function show(
        Request $request,
        int $bggId,
        BggService $bgg
    ): JsonResponse {
        if ($bggId < 1) {
            abort(404);
        }

        try {
            $game = $bgg->game($bggId);

            if (array_key_exists('suggested_ideal_player_counts', $game)) {
                $min = (int) ($game['min_players'] ?? 0);
                $max = (int) ($game['max_players'] ?? 0);

                $game['suggested_ideal_player_counts'] = $min >= 1 && $max >= $min && $max <= 255
                    ? BggGameNumbers::idealPlayerCounts($game['suggested_ideal_player_counts'], $min, $max)
                    : [];
            }

            /*
                   * Nos sirve para avisar en la interfaz
                   * si este juego ya existe en nuestra BD.
                   */
            $existingGame = Game::query()
                ->where('bgg_id', $bggId)
                ->with(['collections' => fn ($query) => $query
                    ->select('game_collections.id')
                    ->where('game_collections.created_by', $request->user()->id)])
                ->first([
                    'id',
                    'name',
                    'is_active',
                ]);

            /*
             * Si todavía no tiene BGG ID, buscamos un juego
             * del usuario con exactamente el mismo nombre.
             *
             * Esto cubre los juegos creados manualmente antes
             * de implementar la integración con BGG.
             */
            $legacyGame = null;

            if (! $existingGame && isset($game['name'])) {
                $legacyGame = Game::query()
                    ->whereNull('bgg_id')
                    ->where('name', $game['name'])
                    ->whereHas(
                        'collections',
                        function ($query) use ($request) {
                            $query->where(
                                'game_collections.created_by',
                                $request->user()->id
                            );
                        }
                    )
                    ->first([
                        'id',
                        'name',
                        'is_active',
                    ]);
            }

            $match = $existingGame ?? $legacyGame;
            if ($match && ! $match->is_active) {
                return response()->json(['message' => Game::INACTIVE_COLLECTION_MESSAGE], 422);
            }

            return response()->json([
                'game' => $game,

                'existing_game' => $existingGame
                  ? [
                      'id' => $existingGame->id,

                      'name' => $existingGame->name,

                      'collection_ids' => $existingGame->collections->modelKeys(),
                  ]
                  : null,

                'legacy_game' => $legacyGame
                  ? [
                      'id' => $legacyGame->id,
                      'name' => $legacyGame->name,
                  ]
                  : null,
            ]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'No se han podido obtener los datos del juego desde BoardGameGeek.',
            ], 502);
        }
    }

    public function searchForExistingGame(
        Request $request,
        Game $game,
        BggService $bgg
    ): JsonResponse {
        $this->authorizeUserGame(
            $request,
            $game
        );

        $validated =
            $request->validate([
                'q' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ]);

        $query =
            trim(
                $validated['q']
                ?? $game->name
            );

        if ($query === '') {
            return response()->json([
                'results' => [],
            ]);
        }

        try {
            return response()->json([
                'results' => $bgg->searchForLink(
                    $query
                ),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(
                [
                    'message' => 'No se ha podido buscar el juego en BoardGameGeek.',
                ],
                502
            );
        }
    }

    public function linkExistingGame(
        Request $request,
        Game $game,
        int $bggId,
        BggService $bgg
    ): RedirectResponse {
        $this->authorizeUserGame(
            $request,
            $game
        );
        $this->authorizeUnsharedGame($request, $game);

        /*
         * Ese BGG ID no puede pertenecer
         * ya a otro Game.
         */
        $duplicate =
            Game::query()
                ->where(
                    'bgg_id',
                    $bggId
                )
                ->where(
                    'id',
                    '<>',
                    $game->id
                )
                ->first();

        if ($duplicate) {
            return back()
                ->withErrors([
                    'bgg_link' => "Ese juego de BGG ya está vinculado a «{$duplicate->name}».",
                ]);
        }

        try {
            $data =
                $bgg->gameForLink(
                    $bggId
                );
        } catch (\Throwable $exception) {
            report($exception);

            return back()
                ->withErrors([
                    'bgg_link' => 'No se han podido obtener los datos de BoardGameGeek.',
                ]);
        }

        $linkedVersion = null;
        try {
            $error = DB::transaction(function () use ($request, $game, $bggId, $data, &$linkedVersion): ?string {
                // BGG puede tardar: no reutilizar la ficha ni los permisos anteriores.
                $originalBggId = $game->bgg_id;
                $game = Game::query()->lockForUpdate()->findOrFail($game->id);

                $this->authorizeUserGame($request, $game);
                $this->authorizeUnsharedGame($request, $game);

                if ($request->has('edit_version') && $request->input('edit_version') !== $game->editVersion()) {
                    return 'La ficha ha cambiado. Recarga la página antes de vincular el juego.';
                }

                // No pisar otra vinculación realizada mientras se consultaba BGG.
                if ($game->bgg_id !== $originalBggId && $game->bgg_id !== $bggId) {
                    return 'La vinculación BGG ha cambiado. Recarga la ficha y vuelve a intentarlo.';
                }

                $duplicate = Game::query()
                    ->where('bgg_id', $bggId)
                    ->where('id', '<>', $game->id)
                    ->first();

                if ($duplicate !== null) {
                    return "Ese juego de BGG ya está vinculado a «{$duplicate->name}».";
                }

                /*
                 * Estos dos sí identifican
                 * el vínculo BGG.
                 */
                $game->bgg_id =
                    $bggId;

                $game->bgg_url =
                    $data['bgg_url'];

                /*
                 * El resto SOLO rellena
                 * valores que estén vacíos.
                 */

                if (
                    ! $game->image_url
                    &&
                    $data['image_url']
                ) {
                    $game->image_url =
                        $data['image_url'];
                }

                if (
                    $game->getAttribute('min_players') === null
                    &&
                    $data['min_players'] !== null
                ) {
                    $game->min_players =
                        $data['min_players'];
                }

                if (
                    $game->getAttribute('max_players') === null
                    &&
                    $data['max_players'] !== null
                ) {
                    $game->max_players =
                        $data['max_players'];
                }

                $game->fill(BggGameNumbers::mergePlaytime(
                    $game->min_playtime,
                    $game->max_playtime,
                    $data['min_playtime'],
                    $data['max_playtime']
                ));

                if (
                    $game->complexity === null
                    &&
                    $data['complexity'] !== null
                ) {
                    $game->complexity =
                        (string) $data['complexity'];
                }

                /*
                 * NO tocamos:
                 *
                 * name
                 * game_mode
                 * descripción
                 * información adicional
                 * youtube
                 * ideales
                 * colecciones
                 * partidas
                 */
                $game->save();

                // La redirección puede leer una edición posterior de otra pestaña.
                if ($request->has('edit_version')) {
                    $linkedVersion = $game->refresh()->editVersion();
                }

                return null;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // La restricción UNIQUE decide si dos fichas reclaman el mismo ID.
            if (! Game::query()->where('bgg_id', $bggId)->where('id', '<>', $game->id)->exists()) {
                throw $exception;
            }

            $error = 'Ese juego de BGG ya está vinculado a otra ficha.';
        }

        if ($error !== null) {
            return back()->withErrors(['bgg_link' => $error]);
        }

        if ($linkedVersion !== null) {
            $request->session()->flash('bgg_link_version.'.$game->id, $linkedVersion);
        }

        return back()->with(
            'success',
            'Juego vinculado con BoardGameGeek. Se han completado los datos que faltaban.'
        );
    }

    private function authorizeUnsharedGame(
        Request $request,
        Game $game
    ): void {
        if ($request->user()->canEditSharedCatalog()) {
            return;
        }

        $userId = (int) $request->user()->id;

        $sharedGame = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $game->id)
            ->where('gc.created_by', '<>', $userId)
            ->exists();

        $sharedExpansion = DB::table('expansions as e')
            ->join('game_collection_expansion as gce', 'gce.expansion_id', '=', 'e.id')
            ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
            ->where('e.game_id', $game->id)
            ->where('gc.created_by', '<>', $userId)
            ->exists();

        $foreignPlays = DB::table('plays')
            ->where('game_id', $game->id)
            ->where(function ($query) use ($userId) {
                $query->where('created_by', '<>', $userId)
                    ->orWhereNull('created_by');
            })
            ->exists();

        $foreignPolls = DB::table('poll_candidates as pc')
            ->join('polls as p', 'p.id', '=', 'pc.poll_id')
            ->where('pc.game_id', $game->id)
            ->where(function ($query) use ($userId) {
                $query->where('p.created_by', '<>', $userId)
                    ->orWhereNull('p.created_by');
            })
            ->exists();

        abort_if(
            $sharedGame || $sharedExpansion || $foreignPlays || $foreignPolls,
            403,
            'No puedes modificar un juego o sus expansiones compartidos con otra cuenta.'
        );
    }

    private function authorizeUserGame(
        Request $request,
        Game $game
    ): void {
        $belongsToUser =
            DB::table(
                'game_collection_game as gcg'
            )
                ->join(
                    'game_collections as gc',
                    'gc.id',
                    '=',
                    'gcg.game_collection_id'
                )
                ->where(
                    'gcg.game_id',
                    $game->id
                )
                ->where(
                    'gc.created_by',
                    $request->user()->id
                )
                ->exists();

        abort_unless(
            $belongsToUser,
            403
        );
    }
}
