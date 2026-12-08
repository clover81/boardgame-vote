<?php

namespace App\Services;

final class BggGameNumbers
{
    public static function playtime(mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        return $parsed === false ? null : $parsed;
    }

    /** @return array{min_playtime: int|null, max_playtime: int|null} */
    public static function playtimeRange(mixed $min, mixed $max): array
    {
        $min = self::playtime($min);
        $max = self::playtime($max);

        if ($min !== null && $max !== null && $min > $max) {
            $min = $max = null;
        }

        return ['min_playtime' => $min, 'max_playtime' => $max];
    }

    public static function complexity(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number >= 1 && $number <= 5 ? round($number, 2) : null;
    }
}
