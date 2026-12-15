<?php

namespace App\Services;

use App\Support\RetryAfter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Espera compartida tras un HTTP 429 de OpenAI por límite de uso: se
 * respeta el Retry-After que indica el proveedor y, si no lo indica, una
 * espera prudente. Como con BGG, varias respuestas a la vez nunca acortan
 * una espera ya registrada.
 */
class OpenAiCooldown
{
    private const KEY = 'openai:game-descriptions:retry-until:v1';

    /** Sin Retry-After en la respuesta. */
    public const DEFAULT_SECONDS = 15 * 60;

    /** Tope razonable ante un valor anómalo del proveedor. */
    public const MAX_SECONDS = 24 * 60 * 60;

    public function retryUntil(): ?int
    {
        $until = (int) Cache::get(self::KEY, 0);

        return $until > now()->getTimestamp() ? $until : null;
    }

    public function secondsRemaining(): int
    {
        return max(0, ($this->retryUntil() ?? 0) - now()->getTimestamp());
    }

    /** Registra la espera de una respuesta 429 y devuelve los segundos que quedan. */
    public function observe(Response $response): int
    {
        $now = now()->getTimestamp();
        $seconds = min(self::MAX_SECONDS, max(1, RetryAfter::seconds($response, $now) ?? self::DEFAULT_SECONDS));
        $until = $now + $seconds;

        Cache::lock(self::KEY.':lock', 10)->block(5, function () use ($until) {
            $latest = max($until, $this->retryUntil() ?? 0);
            Cache::put(self::KEY, $latest, max(1, $latest - now()->getTimestamp()));
        });

        return $this->secondsRemaining();
    }
}
