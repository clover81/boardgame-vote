<?php

namespace App\Passkeys;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * El paquete de claves de acceso convierte cualquier fallo en un mensaje
 * genérico («Invalid credential format», «Unable to verify passkey»), así
 * que no se sabe por qué falló. Se deja el motivo real en el registro: la
 * clase, el mensaje y dónde ocurrió. Nunca la credencial.
 */
class PasskeyFailureLog
{
    public static function record(string $step, Throwable $exception): void
    {
        $origin = $exception;
        while ($origin->getPrevious() !== null) {
            $origin = $origin->getPrevious();
        }

        Log::warning("Passkey {$step} failed", [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'origin' => $origin === $exception ? null : $origin::class.': '.$origin->getMessage(),
            'at' => $origin->getFile().':'.$origin->getLine(),
        ]);
    }
}
