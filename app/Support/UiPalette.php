<?php

namespace App\Support;

use App\Models\User;
use Inertia\Inertia;

/**
 * Paleta de colores de la interfaz.
 *
 * Cada organizador elige la suya y sus invitados la ven igual en las
 * páginas públicas (quedada, votación, catálogo), para que la app tenga
 * el mismo aspecto para todo el grupo.
 */
final class UiPalette
{
    public const ORIGINAL = 'original';

    public const CALM_BLUE = 'calm-blue';

    public static function for(?User $user): string
    {
        if ($user !== null && in_array($user->ui_palette, [self::ORIGINAL, self::CALM_BLUE], true)) {
            return $user->ui_palette;
        }

        $ownerId = filter_var(config('app.original_palette_user_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $user === null || ($ownerId !== false && (int) $user->id === $ownerId)
            ? self::ORIGINAL
            : self::CALM_BLUE;
    }

    /**
     * Muestra la página con la paleta del organizador dueño del contenido.
     */
    public static function useOwnerPalette(User|int|null $owner): void
    {
        if (is_int($owner)) {
            $owner = User::query()->find($owner, ['id', 'ui_palette']);
        }

        if ($owner === null) {
            return;
        }

        Inertia::share('ui_palette', self::for($owner));
    }
}
