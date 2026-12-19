<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Relación entre una ficha y su enlace de BoardGameGeek.
 */
final class BggGameLink
{
    /** Solo una ficha de juego de BGG puede aportar un identificador. */
    public static function gameIdFromUrl(?string $url): ?int
    {
        if ($url === null || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! in_array(strtolower($parts['host'] ?? ''), ['boardgamegeek.com', 'www.boardgamegeek.com'], true)) {
            return null;
        }

        if (in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && preg_match('~^/boardgame/([1-9][0-9]*)(?:/|$)~', $parts['path'] ?? '', $matches)
            && (string) (int) $matches[1] === $matches[1]) {
            return (int) $matches[1];
        }

        throw ValidationException::withMessages([
            'bgg_url' => 'Usa el enlace de la ficha del juego en BoardGameGeek.',
        ]);
    }

    /**
     * Comprueba que el enlace corresponde al juego elegido y devuelve el
     * identificador BGG resultante.
     */
    public static function check(?int $bggId, ?string $url): ?int
    {
        $linkedId = self::gameIdFromUrl($url);
        if ($bggId !== null && $url !== null && $url !== '' && $linkedId !== $bggId) {
            throw ValidationException::withMessages([
                'bgg_url' => 'El enlace no corresponde al juego seleccionado en BoardGameGeek. Corrígelo o deja el campo vacío.',
            ]);
        }

        return $bggId ?? $linkedId;
    }
}
