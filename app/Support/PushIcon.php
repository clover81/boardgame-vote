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
            $color = self::FALLBACK_NAMES[self::normalize($name)] ?? 'neutral';
        }

        return "/icons/meeples/{$color}.png";
    }

    /**
     * Mismo orden que la app: el color guardado del jugador; si no tiene, el de
     * un jugador del organizador con ese nombre; y si no, los nombres de respaldo.
     */
    public static function forPlayer(?int $playerId, ?string $name = null, ?int $ownerId = null): string
    {
        $player = $playerId === null ? null : Player::query()->find($playerId, ['id', 'name', 'color', 'created_by']);
        $name ??= $player?->name;
        $ownerId ??= $player?->created_by;

        $color = $player?->color;
        if (! in_array($color, self::COLORS, true) && $ownerId !== null && $name !== null) {
            $key = self::normalize($name);
            $color = Player::query()->where('created_by', $ownerId)->whereNotNull('color')
                ->get(['name', 'color'])
                ->first(fn (Player $candidate) => self::normalize($candidate->name) === $key)
                ?->color;
        }

        return self::meeple($color, $name);
    }

    private static function normalize(?string $name): string
    {
        return mb_strtolower(trim((string) $name), 'UTF-8');
    }
}
