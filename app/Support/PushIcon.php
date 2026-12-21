<?php

namespace App\Support;

use App\Models\Player;

/**
 * Imagen grande de las notificaciones. Android siempre muestra una a la
 * derecha y, si no se envía, se inventa un círculo con la inicial de la web.
 * Cuando el aviso es de alguien (o para alguien), va su meeple de color;
 * si no, el logo de Clover.
 */
final class PushIcon
{
    public const LOGO = '/icons/signature-192.png';

    /** Los mismos colores que el selector de la app (resources/js/lib/player-colors.ts). */
    public const COLORS = [
        'violet', 'pink', 'yellow', 'teal', 'blue', 'green', 'orange', 'red',
        'indigo', 'sky', 'cyan', 'lime', 'brown', 'maroon', 'fuchsia', 'coral',
    ];

    /** Igual que los nombres de respaldo de la app cuando el jugador no tiene color. */
    private const FALLBACK_NAMES = [
        'alejandro' => 'violet',
        'ana' => 'pink',
        'miki' => 'yellow',
        'alejo' => 'teal',
    ];

    public static function meeple(?string $color, ?string $name = null): string
    {
        if (! in_array($color, self::COLORS, true)) {
            $color = self::FALLBACK_NAMES[mb_strtolower(trim((string) $name), 'UTF-8')] ?? 'neutral';
        }

        return "/icons/meeples/{$color}.png";
    }

    public static function forPlayer(?int $playerId, ?string $name = null): string
    {
        $player = $playerId === null ? null : Player::query()->find($playerId, ['id', 'name', 'color']);

        return self::meeple($player?->color, $name ?? $player?->name);
    }
}
