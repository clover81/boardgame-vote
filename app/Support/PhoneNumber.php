<?php

namespace App\Support;

/**
 * Teléfonos para abrir WhatsApp: se guardan en formato internacional
 * (+34600111222). Un móvil español de 9 cifras sin prefijo se completa con +34.
 */
final class PhoneNumber
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $digits = preg_replace('/[\s().\-\/]/', '', $value) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }

        if (preg_match('/\A[6789]\d{8}\z/', $digits) === 1) {
            $digits = '+34'.$digits;
        }

        return preg_match('/\A\+[1-9]\d{7,14}\z/', $digits) === 1 ? $digits : null;
    }

    /** Solo cifras, como las pide wa.me. */
    public static function forWhatsApp(?string $phone): ?string
    {
        return $phone === null ? null : ltrim($phone, '+');
    }
}
