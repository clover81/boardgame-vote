<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Response;

/**
 * Lee la cabecera Retry-After de una respuesta HTTP: segundos o fecha HTTP.
 * Devuelve los segundos que faltan, o null si no viene o no se entiende.
 */
final class RetryAfter
{
    public static function seconds(Response $response, ?int $now = null): ?int
    {
        $now ??= now()->getTimestamp();
        $header = trim((string) $response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            $parsed = filter_var(ltrim($header, '0') ?: '0', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX - $now],
            ]);

            return $parsed === false ? null : $parsed;
        }

        $date = DateTimeImmutable::createFromFormat(DATE_RFC7231, $header, new DateTimeZone('UTC'));

        return $date === false ? null : max(0, $date->getTimestamp() - $now);
    }
}
