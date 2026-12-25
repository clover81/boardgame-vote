<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Un plazo contado en palabras: «hoy a las 21:00», «mañana a las 9:30» o
 * «el viernes 11 a las 21:00», en la zona horaria indicada.
 */
final class DeadlineLabel
{
    public static function for(CarbonInterface $deadline, string $timezone = 'Europe/Madrid'): string
    {
        $local = $deadline->copy()->setTimezone($timezone)->settings(['locale' => 'es']);
        $today = now($timezone)->startOfDay();
        $time = 'a las '.$local->format('G:i');

        return match (true) {
            $local->isSameDay($today) => "hoy {$time}",
            $local->isSameDay($today->copy()->addDay()) => "mañana {$time}",
            default => 'el '.$local->isoFormat('dddd D').' '.$time,
        };
    }

    /** Un día en palabras: «hoy», «mañana» o «el lunes 4». */
    public static function day(CarbonInterface $date, string $timezone = 'Europe/Madrid'): string
    {
        $day = $date->toDateString();
        $today = now($timezone);

        return match ($day) {
            $today->toDateString() => 'hoy',
            $today->copy()->addDay()->toDateString() => 'mañana',
            default => 'el '.$date->copy()->settings(['locale' => 'es'])->isoFormat('dddd D'),
        };
    }
}
