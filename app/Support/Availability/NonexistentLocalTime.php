<?php

namespace App\Support\Availability;

use InvalidArgumentException;

/** Hora que no existe en el reloj local (se adelanta la hora). */
final class NonexistentLocalTime extends InvalidArgumentException
{
    public function __construct(public readonly string $date, public readonly string $time)
    {
        parent::__construct("Las {$time} del {$date} no existen por el cambio de hora.");
    }
}
