<?php

namespace App\Services;

use App\Exceptions\BggServiceUnavailable;
use App\Support\RetryAfter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

class BggRequestCooldown
{
    private const KEY = 'bgg:request-retry-until:v1';

    public function retryUntil(): ?int
    {
        $until = (int) Cache::get(self::KEY, 0);

        return $until > now()->getTimestamp() ? $until : null;
    }

    public function secondsRemaining(): int
    {
        return max(0, ($this->retryUntil() ?? 0) - now()->getTimestamp());
    }

    public function ensureAvailable(): void
    {
        $remaining = $this->secondsRemaining();

        if ($remaining > 0) {
            throw new BggServiceUnavailable(app(BggRetryCooldown::class)->message($remaining));
        }
    }

    public function observe(Response $response): void
    {
        if ($response->status() !== 429) {
            return;
        }

        $now = now()->getTimestamp();
        $seconds = max(BggRetryCooldown::SECONDS, RetryAfter::seconds($response, $now) ?? 0);

        $until = $now + $seconds;

        // Concurrent 429 responses must never shorten an existing cooldown.
        Cache::lock(self::KEY.':lock', 10)->block(5, function () use ($until) {
            $latest = max($until, $this->retryUntil() ?? 0);
            $ttl = max(1, $latest - now()->getTimestamp());
            Cache::put(self::KEY, $latest, $ttl);
        });
    }
}
