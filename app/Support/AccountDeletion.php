<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Qué impide hoy eliminar una cuenta.
 *
 * Mientras no haya una política de eliminación decidida, solo se borran
 * cuentas sin historial ni datos cuya pérdida sería irreversible: las
 * claves foráneas borrarían en cascada sesiones, votaciones y colecciones,
 * y dejarían las partidas sin dueño.
 */
final class AccountDeletion
{
    /**
     * Lo que se perdería, en el orden en que se enseña.
     *
     * @return list<string>
     */
    public static function blockers(int $userId): array
    {
        $counts = [
            ['jugador', 'jugadores', DB::table('players')->where('created_by', $userId)->count()],
            ['partida', 'partidas', DB::table('plays')->where('created_by', $userId)->count()],
            ['sesión', 'sesiones', DB::table('meetups')->where('created_by', $userId)->count()],
            ['votación', 'votaciones', DB::table('polls')->where('created_by', $userId)->count()],
            ['juego en tus colecciones', 'juegos en tus colecciones', self::collectionItems($userId)],
            ['juego en «Me apetece jugar»', 'juegos en «Me apetece jugar»', DB::table('game_wishlist_items')->where('user_id', $userId)->count()],
            ['juego en «Futuras compras»', 'juegos en «Futuras compras»', DB::table('bgg_purchase_candidates')->where('user_id', $userId)->count()],
        ];

        $blockers = [];
        foreach ($counts as [$one, $many, $count]) {
            if ($count > 0) {
                $blockers[] = $count.' '.($count === 1 ? $one : $many);
            }
        }

        return $blockers;
    }

    /** @param  list<string>  $blockers */
    public static function message(array $blockers): string
    {
        $list = count($blockers) > 1
            ? implode(', ', array_slice($blockers, 0, -1)).' y '.$blockers[array_key_last($blockers)]
            : $blockers[0];

        return 'Por ahora no se puede eliminar una cuenta con historial, porque se perdería para siempre: '
            .$list.'. Tu cuenta sigue intacta y con la sesión abierta.';
    }

    private static function collectionItems(int $userId): int
    {
        $collections = DB::table('game_collections')->where('created_by', $userId)->select('id');

        return DB::table('game_collection_game')->whereIn('game_collection_id', $collections)->count()
            + DB::table('game_collection_expansion')->whereIn('game_collection_id', $collections)->count();
    }
}
