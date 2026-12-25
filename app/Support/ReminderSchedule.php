<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Poll;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cuándo sale el recordatorio de una sesión o votación sin plazo. Con plazo
 * se recuerda unas horas antes de que venza (lo deciden los comandos); sin
 * él, nadie avisaría nunca a quien no responde.
 *
 * Nunca de noche: lo que caería entre las 22:00 y las 9:00 sale a las 9:00.
 */
final class ReminderSchedule
{
    /** Sin plazo, se recuerda la asistencia dos días antes. */
    public const ATTENDANCE_HOURS_BEFORE = 48;

    /** Sin plazo, se recuerda votar un día después de abrir la votación. */
    public const VOTING_HOURS_AFTER = 24;

    /** Inicio de la sesión: su primera hora, o las 9:00 si no tiene. */
    public static function sessionStart(Meetup $meetup): CarbonImmutable
    {
        return MeetupCalendar::timedRange($meetup)['start']
            ?? CarbonImmutable::createFromFormat('!Y-m-d H:i', $meetup->starts_on->toDateString().' 09:00', self::zone($meetup));
    }

    /**
     * Dos días antes; si la invitación salió con menos margen, a mitad de
     * camino entre el envío y la sesión.
     */
    public static function attendanceAt(Meetup $meetup): ?CarbonImmutable
    {
        if ($meetup->response_deadline_at !== null) {
            return null;
        }

        $start = self::sessionStart($meetup);
        $opened = CarbonImmutable::instance($meetup->opened_at ?? $meetup->created_at ?? now());
        $at = max($start->subHours(self::ATTENDANCE_HOURS_BEFORE), self::midpoint($opened, $start));

        return self::awake($at, $meetup, $start);
    }

    /**
     * Un día después de abrirla; si la sesión es antes, a mitad de camino.
     * Solo votaciones de sesión que aún no ha empezado.
     */
    public static function votingAt(Poll $poll, Meetup $meetup): ?CarbonImmutable
    {
        if ($poll->voting_deadline_at !== null || $poll->opened_at === null) {
            return null;
        }

        $start = self::sessionStart($meetup);
        $opened = CarbonImmutable::instance($poll->opened_at);
        $at = min($opened->addHours(self::VOTING_HOURS_AFTER), self::midpoint($opened, $start));

        return self::awake($at, $meetup, $start);
    }

    /** Lo pasa a las 9:00 si cae de noche; null si así ya llega tarde. */
    private static function awake(CarbonImmutable $at, Meetup $meetup, CarbonImmutable $start): ?CarbonImmutable
    {
        $local = $at->setTimezone(self::zone($meetup));

        if ($local->hour >= 22) {
            $local = $local->addDay()->setTime(9, 0);
        } elseif ($local->hour < 9) {
            $local = $local->setTime(9, 0);
        }

        return $local->lessThan($start) ? $local : null;
    }

    private static function midpoint(CarbonInterface $from, CarbonInterface $to): CarbonImmutable
    {
        return CarbonImmutable::instance($from)->addSeconds(intdiv(max(0, $to->getTimestamp() - $from->getTimestamp()), 2));
    }

    private static function zone(Meetup $meetup): string
    {
        return $meetup->timezone ?: 'Europe/Madrid';
    }
}
