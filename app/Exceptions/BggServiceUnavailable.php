<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Error que afecta a todas las consultas a BGG y no solo a un juego:
 * límite de consultas (429, o la espera compartida aún activa), token
 * rechazado (401/403), error del servidor (5xx) o sin conexión. Seguir con
 * el resto del lote solo acumularía esperas y errores con la misma causa.
 */
final class BggServiceUnavailable extends RuntimeException
{
    public static function affectsService(Response $response): bool
    {
        $status = $response->status();

        return $status === 429 || $status === 401 || $status === 403 || $status >= 500;
    }
}
