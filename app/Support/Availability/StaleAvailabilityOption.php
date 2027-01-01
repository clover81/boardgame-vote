<?php

namespace App\Support\Availability;

use RuntimeException;

/**
 * La opción revisada en el resumen ya no existe: alguien cambió su
 * disponibilidad, el organizador cambió los días o la hora ya pasó.
 */
final class StaleAvailabilityOption extends RuntimeException
{
    public const MESSAGE = 'La disponibilidad ha cambiado desde que abriste el resumen. Revisa las opciones y elige de nuevo.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
