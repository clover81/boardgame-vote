<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Facades\DB;

/**
 * Un usuario accede a la ficha de un juego mientras lo tenga en alguna de
 * sus colecciones.
 */
final class GameAccess
{
    public static function userHasGame(int $userId, int $gameId): bool
    {
        return DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $gameId)
            ->where('gc.created_by', $userId)
            ->exists();
    }

    public static function authorize(int $userId, Game $game): void
    {
        abort_unless(self::userHasGame($userId, (int) $game->id), 403);
    }
}
