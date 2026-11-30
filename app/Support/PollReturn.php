<?php

namespace App\Support;

final class PollReturn
{
    /** @return array{back?: string} */
    public static function query(mixed $back): array
    {
        return is_string($back) && ($back === '/statistics' || str_starts_with($back, '/polls?'))
            ? ['back' => $back]
            : [];
    }
}
