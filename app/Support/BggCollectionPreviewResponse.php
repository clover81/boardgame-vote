<?php

namespace App\Support;

use App\Models\GameCollection;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Vista previa de la sincronización con BGG: qué juegos y expansiones se
 * añadirían y cuáles se podrían retirar. Respeta la espera tras un límite
 * de BGG y guarda la consulta unos minutos.
 */
final class BggCollectionPreviewResponse
{
    public static function make(
        GameCollection $collection,
        BggCollectionService $bgg,
        BggRetryCooldown $cooldown
    ): JsonResponse {
        $username = trim(
            (string) $collection->bgg_username
        );

        if ($username === '') {
            return response()->json([
                'message' => 'Esta colección no está vinculada a ninguna cuenta de BoardGameGeek.',
            ], 422);
        }

        $remaining = $cooldown->secondsRemaining($collection);

        if ($remaining > 0) {
            return response()->json([
                'message' => $cooldown->message($remaining),
                'retry_after_seconds' => $remaining,
            ], 429);
        }

        try {
            $fromCache = Cache::has($collection->bggPreviewCacheKey());

            // Una vista previa repetida durante unos minutos no debe
            // multiplicar las peticiones a BGG (que aplica límites).
            $preview = Cache::remember(
                $collection->bggPreviewCacheKey(),
                now()->addMinutes(5),
                fn () => $bgg->preview($username)
            );
        } catch (\Throwable $exception) {
            report($exception);

            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'No se pudo conectar con BoardGameGeek. Inténtalo más tarde.';

            if (BggRetryCooldown::isRateLimitMessage($message)) {
                $seconds = $cooldown->register($collection);

                return response()->json([
                    'message' => $cooldown->message($seconds),
                    'retry_after_seconds' => $seconds,
                ], 429);
            }

            return response()->json([
                'message' => $message,
            ], 503);
        }

        return response()->json([
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
            ],
            'username' => $username,
            'from_cache' => $fromCache,
            ...$preview,

            // Igual que en la sincronización, una lista vacía de juegos
            // no permite recomendar bajas de forma fiable.
            ...($preview['games'] === [] ? ['removal_review_unavailable' => true] : []),
            'removal_candidates' => $preview['games'] === []
                ? []
                : $bgg->removalCandidates($collection, $preview),
            'expansion_removal_candidates' => $preview['games'] === []
                ? []
                : $bgg->expansionRemovalCandidates($collection, $preview),
        ]);
    }
}
