<?php

namespace App\Support;

use App\Models\Meetup;
use Carbon\CarbonImmutable;

/**
 * El día después de la sesión, a media mañana, se recuerda al organizador
 * registrar lo que se jugó: sin eso los invitados no ven quién ganó y las
 * estadísticas se quedan cojas. Una sola vez por sesión.
 */
final class MeetupPlayReminder
{
    /** Hora local del día siguiente a la que sale. */
    public const TIME = '10:00';

    /** Días después de la sesión en que aún tiene sentido recordarlo. */
    public const MAX_DAYS_AFTER = 3;

    public static function due(Meetup $meetup): bool
    {
        $zone = $meetup->timezone ?: 'Europe/Madrid';
        $now = CarbonImmutable::now($zone);
        $from = CarbonImmutable::createFromFormat('!Y-m-d H:i', $meetup->starts_on->toDateString().' '.self::TIME, $zone)->addDay();

        return $now->greaterThanOrEqualTo($from)
            && $now->lessThan($from->addDays(self::MAX_DAYS_AFTER));
    }

    /**
     * Qué falta y adónde lleva el aviso; null si ya no falta nada.
     *
     * @return array{title: string, body: string, url: string}|null
     */
    public static function content(Meetup $meetup): ?array
    {
        $journey = MeetupJourney::forOrganizer($meetup);

        if (! $journey->playPending()) {
            return null;
        }

        $pending = $journey->pendingPlaySlots();
        $parts = array_map(function (array $slot) use ($meetup): string {
            $detail = match (true) {
                $slot['tied'] => 'empate por resolver',
                $slot['winner'] !== null => $slot['winner'],
                default => null,
            };
            $name = $meetup->has_second_game ? 'la '.MeetupPollSlots::name($slot['slot']) : 'la partida';

            return $detail !== null ? "{$name} ({$detail})" : $name;
        }, $pending);

        $body = match (count($parts)) {
            0 => 'Falta registrar a qué jugasteis.',
            1 => "Falta registrar {$parts[0]}.",
            default => 'Falta registrar '.implode(', ', array_slice($parts, 0, -1)).' y '.end($parts).'.',
        };

        // Con una sola partida pendiente se abre directamente su registro.
        $only = count($pending) === 1 ? $pending[0] : null;
        $url = match (true) {
            $only !== null && $only['poll_id'] !== null && ! $only['tied'] => route('plays.create-from-poll', $only['poll_id']),
            $only !== null && $only['poll_id'] !== null => route('polls.show', $only['poll_id']),
            default => route('meetups.show', $meetup->id),
        };

        return [
            'title' => "¿Cómo fue {$meetup->name}?",
            'body' => $body,
            'url' => $url,
        ];
    }
}
