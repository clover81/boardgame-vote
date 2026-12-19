<?php

namespace App\Support;

use App\Models\Poll;

final class PollReturn
{
    /** @return array{back?: string} */
    public static function query(mixed $back): array
    {
        return is_string($back) && (
            in_array($back, ['/dashboard', '/statistics', '/games'], true)
            || str_starts_with($back, '/games?')
            || preg_match('~\A/games/[1-9][0-9]*(?:\?[^#\r\n]*)?\z~', $back) === 1
            || str_starts_with($back, '/polls?')
        ) ? ['back' => $back] : [];
    }

    /**
     * Parámetros para volver a la ficha de la votación conservando de dónde
     * venía el organizador.
     *
     * @return array{poll: Poll, back?: string, from?: 'meetup'}
     */
    public static function show(Poll $poll): array
    {
        return [
            'poll' => $poll,
            ...self::query(request()->query('back')),
            ...($poll->meetup_id !== null && request()->query('from') === 'meetup' ? ['from' => 'meetup'] : []),
        ];
    }
}
