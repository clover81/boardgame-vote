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
 * - rate_limit: HTTP 429 por límite de uso. Se respeta el Retry-After del
 *   proveedor con una espera compartida, sin gastar intentos.
 * - quota: HTTP 429 por saldo o cuota económica agotada. No se arregla
 *   esperando unos minutos: se pausa todo un día y se avisa en el registro.
 */
final class GameDescriptionFailed extends RuntimeException
{
    /** @param 'config'|'permanent'|'transient'|'rate_limit'|'quota' $kind */
    public function __construct(string $message, public readonly string $kind)
    {
        parent::__construct($message);
    }

    /** Códigos de OpenAI que indican saldo o cuota económica agotados. */
    private const QUOTA_CODES = ['insufficient_quota', 'billing_hard_limit_reached', 'billing_not_active'];

    /** @return 'config'|'permanent'|'transient'|'rate_limit'|'quota' */
    public static function kindForStatus(int $status, ?string $code = null, ?string $type = null): string
    {
        return match (true) {
            in_array($code, self::QUOTA_CODES, true) || in_array($type, self::QUOTA_CODES, true) => 'quota',
            $status === 429 => 'rate_limit',
            $status === 401, $status === 403 => 'config',
            $status === 408, $status === 409, $status >= 500 => 'transient',
            $status >= 400 => 'permanent',
            default => 'transient',
        };
    }
}
