<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Fallo al generar una descripción con IA, con su tipo para decidir qué
 * hacer con el trabajo:
 * - config: falta la clave o el proveedor la rechaza (401/403). No es culpa
 *   del juego: se pausa el procesamiento y el trabajo espera.
 * - permanent: la petición no es válida (400/404/422...). Repetirla daría
 *   el mismo error: el trabajo falla sin reintentos.
 * - transient: error del proveedor (5xx), respuesta incompleta o textos que
 *   no cumplen los límites. Pocos reintentos y cada vez más espaciados.
 * - rate_limit: HTTP 429, lo gestiona su propio limitador.
 */
final class GameDescriptionFailed extends RuntimeException
{
    /** @param 'config'|'permanent'|'transient'|'rate_limit' $kind */
    public function __construct(string $message, public readonly string $kind)
    {
        parent::__construct($message);
    }

    /** @return 'config'|'permanent'|'transient'|'rate_limit' */
    public static function kindForStatus(int $status): string
    {
        return match (true) {
            $status === 429 => 'rate_limit',
            $status === 401, $status === 403 => 'config',
            $status === 408, $status === 409, $status >= 500 => 'transient',
            $status >= 400 => 'permanent',
            default => 'transient',
        };
    }
}
