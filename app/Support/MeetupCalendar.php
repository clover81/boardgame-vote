<?php

namespace App\Support;

use App\Models\Meetup;
use Carbon\CarbonImmutable;

final class MeetupCalendar
{
    public static function startsAt(Meetup $meetup): ?CarbonImmutable
    {
        return $meetup->first_game_time
            ? self::at($meetup, $meetup->first_game_time)
            : null;
    }

    public static function endsAt(Meetup $meetup, CarbonImmutable $start): CarbonImmutable
    {
        $otherTimes = array_filter([
            $meetup->has_second_game ? $meetup->second_game_time : null,
            $meetup->has_dinner ? $meetup->dinner_time : null,
        ]);

        $lastActivity = max([
            $start,
            ...array_map(fn (string $time) => self::at($meetup, $time), $otherTimes),
        ]);

        // Reservar una hora editable a partir del inicio de la última actividad.
        return $lastActivity->addHour();
    }

    public static function googleUrl(Meetup $meetup): string
    {
        $start = self::startsAt($meetup);
        $timeZones = [];

        if ($start === null) {
            $dates = $meetup->starts_on->format('Ymd').'/'.$meetup->starts_on->copy()->addDay()->format('Ymd');
        } else {
            $end = self::endsAt($meetup, $start);
            $dates = $start->utc()->format('Ymd\THis\Z').'/'.$end->utc()->format('Ymd\THis\Z');
            $timeZones = ['stz' => $meetup->timezone, 'etz' => $meetup->timezone];
        }

        return 'https://calendar.google.com/calendar/r/eventedit?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $meetup->name,
            'dates' => $dates,
            ...$timeZones,
            'details' => self::description($meetup),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function description(Meetup $meetup): string
    {
        $lines = ['Primera partida: '.self::timeLabel($meetup->first_game_time)];

        if ($meetup->has_second_game) {
            $lines[] = 'Segunda partida: '.self::timeLabel($meetup->second_game_time);
        }

        if ($meetup->has_dinner) {
            $lines[] = 'Cena: '.self::timeLabel($meetup->dinner_time);
        }

        if ($meetup->description) {
            $lines[] = '';
            $lines[] = $meetup->description;
        }

        $lines[] = '';
        $lines[] = 'Organizado con Partidas Clover.';

        return implode("\n", $lines);
    }

    private static function at(Meetup $meetup, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            $meetup->starts_on->toDateString().' '.substr($time, 0, 5),
            $meetup->timezone
        );
    }

    private static function timeLabel(?string $time): string
    {
        return $time ? substr($time, 0, 5).' h' : 'Por concretar';
    }
}
