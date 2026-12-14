<?php

namespace App\Services;

use App\Models\GameCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class BggRetryCooldown
{
    public const SECONDS = 900;

    public const SUCCESS_SECONDS = 300;

    private function key(GameCollection $collection): string
    {
        return 'bgg:retry-after:collection:'.$collection->id;
    }

    public function retryUntil(GameCollection $collection): ?int
    {
        $until = max(
            (int) Cache::get($this->key($collection), 0),
            app(BggRequestCooldown::class)->retryUntil() ?? 0
        );

        return $until > now()->getTimestamp() ? $until : null;
    }

    public function secondsRemaining(GameCollection $collection): int
    {
        return max(0, ($this->retryUntil($collection) ?? 0) - now()->getTimestamp());
    }

    public function register(GameCollection $collection): int
    {
        // A request blocked locally must not extend an existing API cooldown.
        $remaining = $this->secondsRemaining($collection);
        if ($remaining > 0) {
            return $remaining;
        }

        $until = now()->getTimestamp() + self::SECONDS;

        Cache::put($this->key($collection), $until, self::SECONDS);

        return self::SECONDS;
    }

    public function syncUntil(GameCollection $collection): ?int
    {
        if ($collection->bgg_last_synced_at === null) {
            return null;
        }

        $until = Carbon::parse($collection->bgg_last_synced_at)->getTimestamp()
            + self::SUCCESS_SECONDS;

        return $until > now()->getTimestamp() ? $until : null;
    }

    public function syncSecondsRemaining(GameCollection $collection): int
    {
        return max(0, ($this->syncUntil($collection) ?? 0) - now()->getTimestamp());
    }

    public function syncMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return 'La colección se ha sincronizado recientemente. '
            .'Podrás volver a importar novedades en aproximadamente '
            .$minutes.' minuto'.($minutes === 1 ? '' : 's').'.';
    }

    /**
     * Un error de BGG por límite de consultas. Busca el código HTTP 429
     * completo: un número 429 cualquiera (una cantidad de juegos, un
     * identificador BGG) no lo es.
     */
    public static function isRateLimitMessage(string $message): bool
    {
        return preg_match('/\bHTTP 429\b/', $message) === 1;
    }

    public function message(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return 'BoardGameGeek está limitando las consultas (HTTP 429). '
            .'Podrás reintentarlo en aproximadamente '
            .$minutes.' minuto'.($minutes === 1 ? '' : 's').'. '
            .'Ese plazo no garantiza que BGG haya retirado su limitación.';
    }
}
