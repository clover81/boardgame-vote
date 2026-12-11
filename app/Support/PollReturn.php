<?php

namespace App\Support;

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
}
