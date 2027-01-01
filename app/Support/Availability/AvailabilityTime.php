<?php

namespace App\Support\Availability;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Horas de pared de Europe/Madrid ↔ instantes reales.
 *
 * - Un horario cuyo fin no es posterior al inicio termina al día siguiente
 *   (20:00–02:00).
 * - Una hora que no existe (las 02:30 del último domingo de marzo) se
 *   rechaza; una que existe dos veces (las 02:30 del último domingo de
 *   octubre) es la primera vez que la marca el reloj.
 * - Las franjas avanzan en pasos reales: la noche del cambio de hora, de
 *   00:00 a 04:00 hay 3 h (marzo) o 5 h (octubre).
 */
final class AvailabilityTime
{
    public const MAX_WINDOW_MINUTES = 24 * 60;

    /** Instante real de una hora de pared; null si esa hora no existe. */
    public static function wall(string $date, string $time, string $timezone): ?CarbonImmutable
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) || ! preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $time)) {
            throw new InvalidArgumentException('Fecha u hora no válida.');
        }

        $wall = "{$date} {$time}";
        $instant = CarbonImmutable::createFromFormat('Y-m-d H:i', $wall, $timezone);

        if ($instant === null || $instant->format('Y-m-d H:i') !== $wall) {
            return null;
        }

        // Hora repetida al retrasar el reloj: la primera vez que ocurre.
        $earlier = $instant->subHour();

        return $earlier->format('Y-m-d H:i') === $wall ? $earlier : $instant;
    }

    /**
     * Inicio y fin reales de un horario. El fin que no es posterior al
     * inicio cae al día siguiente.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function window(string $date, string $start, string $end, string $timezone): array
    {
        $from = self::wall($date, $start, $timezone);

        if ($from === null) {
            throw new NonexistentLocalTime($date, $start);
        }

        $endDate = $end > $start ? $date : CarbonImmutable::parse($date)->addDay()->toDateString();
        $to = self::wall($endDate, $end, $timezone);

        if ($to === null) {
            throw new NonexistentLocalTime($endDate, $end);
        }

        if ($to->lessThanOrEqualTo($from) || $from->diffInMinutes($to) > self::MAX_WINDOW_MINUTES) {
            throw new InvalidArgumentException('El horario no puede durar más de 24 horas.');
        }

        return [$from->utc(), $to->utc()];
    }

    /**
     * Inicios de cada franja del horario, en pasos reales de $minutes.
     *
     * @return list<CarbonImmutable>
     */
    public static function grid(CarbonImmutable $start, CarbonImmutable $end, int $minutes): array
    {
        $slots = [];

        for ($at = $start; $at->lessThan($end); $at = $at->addMinutes($minutes)) {
            $slots[] = $at;
        }

        return $slots;
    }

    public static function label(CarbonImmutable $instant, string $timezone): string
    {
        return $instant->setTimezone($timezone)->format('H:i');
    }
}
