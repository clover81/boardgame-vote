<?php

namespace App\Support;

use App\Models\Player;
use Illuminate\Support\Facades\DB;

/**
 * Enlace de avisos de un jugador: abre la página para instalar la app y
 * activar las notificaciones sin cuenta. Sirve para un solo móvil: al
 * activarlas deja de funcionar, y generar otro anula el anterior.
 */
class PlayerAlertsLink
{
    public const TOKEN_PATTERN = '[a-f0-9]{64}';

    public static function issue(Player $player): string
    {
        $token = bin2hex(random_bytes(32));

        $player->forceFill(['alerts_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public static function url(Player $player, string $token): string
    {
        return route('player-alerts.show', ['player' => $player->id, 'token' => $token]);
    }

    public static function find(int $playerId, string $token): ?Player
    {
        if (preg_match('/\A'.self::TOKEN_PATTERN.'\z/', $token) !== 1) {
            return null;
        }

        $player = Player::query()->whereKey($playerId)->first();

        if (
            $player === null
            || ! $player->is_active
            || $player->created_by === null
            || $player->alerts_token_hash === null
            || ! hash_equals($player->alerts_token_hash, hash('sha256', $token))
        ) {
            return null;
        }

        return $player;
    }

    public static function matches(Player $player, ?string $token): bool
    {
        return is_string($token)
            && $player->alerts_token_hash !== null
            && hash_equals($player->alerts_token_hash, hash('sha256', $token));
    }

    /** Lo gasta de forma atómica: si dos móviles lo usan a la vez, solo vale uno. */
    public static function consume(Player $player, string $token): bool
    {
        return DB::table('players')
            ->where('id', $player->id)
            ->where('alerts_token_hash', hash('sha256', $token))
            ->update(['alerts_token_hash' => null]) === 1;
    }
}
