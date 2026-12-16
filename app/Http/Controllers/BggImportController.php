<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\BggService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class BggImportController extends Controller
{
    public function search(
        Request $request,
        BggService $bggService
    ): JsonResponse {
        $validated = $request->validate([
            'query' => [
                'required',
                'string',
                'min:2',
                'max:255',
            ],
        ]);

        try {
            $results = $bggService->search($validated['query']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'query' => $exception->getMessage(),
            ]);
        }

        $bggIds = collect($results)
            ->pluck('bgg_id')
            ->values();

        $existingGames = Game::query()
            ->whereIn('bgg_id', $bggIds)
            ->get(['id', 'bgg_id'])
            ->keyBy('bgg_id');

        $results = collect($results)
            ->map(function (array $result) use ($existingGames) {
                $existing = $existingGames->get($result['bgg_id']);

                return [
                    ...$result,
                    'existing_game_id' => $existing?->id,
                ];
            })
            ->values();

        return response()->json([
            'results' => $results,
        ]);
    }

    private function gameIdFromUrl(string $url): ?int
    {
        $parts = parse_url($url);
        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || ! in_array(strtolower($parts['host'] ?? ''), ['boardgamegeek.com', 'www.boardgamegeek.com'], true)
            || ! preg_match('~^/boardgame/([1-9][0-9]*)(?:/|$)~', $parts['path'] ?? '', $matches)) {
            return null;
        }

        return (string) (int) $matches[1] === $matches[1] ? (int) $matches[1] : null;
    }

    private function existingGame(int $bggId): ?Game
    {
        // La identidad explícita prevalece incluso si la ficha está inactiva.
        $linked = Game::query()->where('bgg_id', $bggId)->first();
        if ($linked !== null) {
            return $linked;
        }

        // LIKE solo reduce candidatos. La URL completa decide la coincidencia.
        $candidates = Game::query()
            ->whereNull('bgg_id')
            ->where('bgg_url', 'like', "%/boardgame/{$bggId}%")
            ->cursor();

        $match = null;
        foreach ($candidates as $candidate) {
            if ($this->gameIdFromUrl((string) $candidate->bgg_url) !== $bggId) {
                continue;
            }

            if ($match !== null) {
                throw ValidationException::withMessages([
                    'url' => 'Varias fichas manuales tienen este enlace de BGG. Revisa las fichas antes de añadir el juego.',
                ]);
            }
            $match = $candidate;
        }

        return $match;
    }

    public function preview(
        Request $request,
        BggService $bggService
    ): JsonResponse {
        $validated =
            $request->validate([
                'url' => [
                    'required',
                    'string',
                    'max:2048',
                ],
            ]);

        $input = trim($validated['url']);
        if (ctype_digit($input)) {
            $digits = ltrim($input, '0');
            $bggId = (string) (int) $digits === $digits ? (int) $digits : null;
        } else {
            $bggId = $this->gameIdFromUrl($input);
        }

        if (! $bggId) {
            throw ValidationException::withMessages([
                'url' => 'Introduce una URL válida de BoardGameGeek o un ID numérico.',
            ]);
        }

        try {
            // Métodos actuales del servicio BGG.
            $game = $bggService->game($bggId);
            if ((isset($game['bgg_id']) && $game['bgg_id'] !== $bggId)
                || (isset($game['bgg_url']) && $this->gameIdFromUrl($game['bgg_url']) !== $bggId)) {
                throw new RuntimeException('BGG ha devuelto otra ficha.');
            }

            $game['expansions'] =
                $bggService->expansionsForGame($bggId);
        } catch (RuntimeException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'url' => 'No se han podido obtener los datos desde BoardGameGeek.',
            ]);
        }

        $existingGame = $this->existingGame($bggId);
        $existingGameData = null;

        if ($existingGame) {
            if (! $existingGame->is_active) {
                throw ValidationException::withMessages(['url' => Game::INACTIVE_COLLECTION_MESSAGE]);
            }

            $existingGame->load([
                'collections' => function ($query) use (
                    $request
                ) {
                    $query
                        ->where(
                            'created_by',
                            $request
                                ->user()
                                ->id
                        )
                        ->orderByDesc(
                            'is_default'
                        )
                        ->orderBy('name');
                },
            ]);

            $existingGameData = [
                'id' => $existingGame->id,

                'name' => $existingGame->name,

                'image_url' => $existingGame->image_url,

                'bgg_id' => $existingGame->bgg_id,

                /*
             * Colecciones de ESTE usuario.
             */
                'collection_ids' => $existingGame
                    ->collections
                    ->pluck('id')
                    ->values(),

                'collections' => $existingGame
                    ->collections
                    ->map(
                        fn ($collection) => [
                            'id' => $collection->id,

                            'name' => $collection->name,
                        ]
                    )
                    ->values(),
            ];
        }

        return response()->json([
            'game' => $game,

            'existing_game' => $existingGameData,
        ]);
    }
}
