<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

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
            throw new RuntimeException(app(BggRetryCooldown::class)->message($remaining));
        }
    }

    public function observe(Response $response): void
    {
        if ($response->status() !== 429) {
            return;
        }

        $now = now()->getTimestamp();
        $header = trim((string) $response->header('Retry-After'));
        $seconds = BggRetryCooldown::SECONDS;

        if (ctype_digit($header)) {
            $parsed = filter_var(ltrim($header, '0') ?: '0', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX - $now],
            ]);
            if ($parsed !== false) {
                $seconds = max($seconds, $parsed);
            }
        } elseif ($header !== '') {
            $date = DateTimeImmutable::createFromFormat(DATE_RFC7231, $header, new DateTimeZone('UTC'));
            if ($date !== false) {
                $seconds = max($seconds, $date->getTimestamp() - $now);
            }
        }

        $until = $now + $seconds;

        // Concurrent 429 responses must never shorten an existing cooldown.
        Cache::lock(self::KEY.':lock', 10)->block(5, function () use ($until) {
            $latest = max($until, $this->retryUntil() ?? 0);
            $ttl = max(1, $latest - now()->getTimestamp());
            Cache::put(self::KEY, $latest, $ttl);
        });
    }
}
