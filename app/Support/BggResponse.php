<?php

namespace App\Support;

use App\Exceptions\BggServiceUnavailable;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Interpretación única de las respuestas de BGG para todos los servicios.
 *
 * Solo un HTTP 200 trae los datos pedidos. Un 202 también es «correcto» para
 * HTTP, pero BGG lo usa para decir que todavía está preparando la respuesta:
 * leerlo daría listas vacías, XML no válido o expansiones mal clasificadas.
 */
final class BggResponse
{
    public const PREPARING_MESSAGE = 'BGG todavía está preparando los datos (HTTP 202). Vuelve a intentarlo en unos minutos.';

    /**
     * Lanza una excepción si la respuesta no trae los datos.
     * Los errores que afectan a todo BGG (202, 429, 401/403, 5xx) lanzan
     * BggServiceUnavailable para detener el resto de consultas.
     *
     * @param  string  $prefix  Comienzo del mensaje de error, seguido de «HTTP <código>».
     */
    public static function ensureReady(Response $response, string $prefix = 'BGG ha respondido con'): void
    {
        $status = $response->status();

        if ($status === 200) {
            return;
        }

        if ($status === 202) {
            throw new BggServiceUnavailable(self::PREPARING_MESSAGE);
        }

        $message = "{$prefix} HTTP {$status}.";

        throw BggServiceUnavailable::affectsService($response) || $response->successful()
            ? new BggServiceUnavailable($message)
            : new RuntimeException($message);
    }
}
