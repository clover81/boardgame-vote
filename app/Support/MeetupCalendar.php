<?php

namespace App\Support;

use App\Models\Meetup;
use Carbon\CarbonImmutable;

final class MeetupCalendar
{
    /** @return array{start: CarbonImmutable, end: CarbonImmutable}|null */
    public static function timedRange(Meetup $meetup): ?array
    {
        $times = array_filter([
            $meetup->first_game_time,
            $meetup->has_second_game ? $meetup->second_game_time : null,
            $meetup->has_dinner ? $meetup->dinner_time : null,
        ]);

        if ($times === []) {
            return null;
        }

        $activities = array_map(fn (string $time) => self::at($meetup, $time), $times);

        return [
            'start' => min($activities),
            // Reservar una hora editable a partir del inicio de la última actividad.
            'end' => max($activities)->addHour(),
        ];
    }

    /**
     * Archivo iCalendar de la sesión. El UID es estable, así que volver a
     * importarlo actualiza el evento en lugar de duplicarlo.
     */
    public static function ics(Meetup $meetup, ?string $link = null): string
    {
        return self::document(self::event($meetup, $link, $link), [
            'METHOD:PUBLISH',
        ]);
    }

    /**
     * Calendario al que suscribirse: todas las sesiones de una cuenta. El
     * programa de calendario lo vuelve a pedir cada cierto tiempo, así que
     * los cambios y las cancelaciones le llegan solos.
     *
     * @param  iterable<array{0: Meetup, 1: string}>  $events  Sesión y enlace para abrirla en la app.
     */
    public static function feed(iterable $events, string $name): string
    {
        $lines = [];

        foreach ($events as [$meetup, $url]) {
            array_push($lines, ...self::event($meetup, null, $url));
        }

        return self::document($lines, [
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($name),
            'X-WR-TIMEZONE:Europe/Madrid',
            // Pedir al programa que lo actualice cada hora (no todos hacen caso).
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ]);
    }

    /**
     * @param  list<string>  $events
     * @param  list<string>  $header
     */
    private static function document(array $events, array $header): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Clover//Partidas//ES',
            'CALSCALE:GREGORIAN',
            ...$header,
            ...$events,
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::foldLine(...), $lines))."\r\n";
    }

    /**
     * Un evento de la sesión. El UID es estable, así que volver a importarlo
     * actualiza el evento en lugar de duplicarlo.
     *
     * @return list<string>
     */
    private static function event(Meetup $meetup, ?string $link, ?string $url): array
    {
        $range = self::timedRange($meetup);

        $lines = [
            'BEGIN:VEVENT',
            'UID:'.hash('sha256', (string) $meetup->public_token).'@clover',
            'DTSTAMP:'.($meetup->updated_at ?? now())->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.self::escape($meetup->name),
        ];

        if ($meetup->updated_at !== null) {
            $lines[] = 'LAST-MODIFIED:'.$meetup->updated_at->copy()->utc()->format('Ymd\THis\Z');
        }

        if ($range !== null) {
            $lines[] = 'DTSTART:'.$range['start']->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$range['end']->utc()->format('Ymd\THis\Z');
        } else {
            // Si no conocemos la hora, crear un evento de día completo.
            $lines[] = 'DTSTART;VALUE=DATE:'.$meetup->starts_on->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$meetup->starts_on->copy()->addDay()->format('Ymd');
        }

        $description = self::description($meetup, $link);

        if ($link === null && $url !== null) {
            $description .= "\n\nÁbrela en Clover: ".$url;
        }

        $lines[] = 'DESCRIPTION:'.self::escape($description);

        if ($url !== null) {
            $lines[] = 'URL:'.$url;
        }

        // Aviso en el móvil 2 horas antes; sin hora, a las 9:00 de ese día.
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:'.self::escape($meetup->name);
        $lines[] = $range !== null ? 'TRIGGER:-PT2H' : 'TRIGGER:PT9H';
        $lines[] = 'END:VALARM';

        $lines[] = 'END:VEVENT';

        return $lines;
    }

    public static function filename(Meetup $meetup): string
    {
        return 'clover-sesion-'.$meetup->id.'.ics';
    }

    public static function googleUrl(Meetup $meetup, ?string $link = null): string
    {
        $range = self::timedRange($meetup);
        $timeZones = [];

        if ($range === null) {
            $dates = $meetup->starts_on->format('Ymd').'/'.$meetup->starts_on->copy()->addDay()->format('Ymd');
        } else {
            $dates = $range['start']->utc()->format('Ymd\THis\Z').'/'.$range['end']->utc()->format('Ymd\THis\Z');
            $timeZones = ['stz' => $meetup->timezone, 'etz' => $meetup->timezone];
        }

        return 'https://calendar.google.com/calendar/r/eventedit?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $meetup->name,
            'dates' => $dates,
            ...$timeZones,
            'details' => self::description($meetup, $link),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function description(Meetup $meetup, ?string $link = null): string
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

        if ($link !== null) {
            $lines[] = '';
            $lines[] = 'Tu enlace: '.$link;
        }

        $lines[] = '';
        $lines[] = 'Organizado con Clover.';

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

    private static function escape(string $value): string
    {
        return str_replace(
            ['\\', "\r\n", "\r", "\n", ';', ','],
            ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'],
            $value
        );
    }

    // Respetar UTF-8 y el límite de 75 bytes por línea de iCalendar.
    private static function foldLine(string $line): string
    {
        $parts = [];
        $limit = 75;

        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }

        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
