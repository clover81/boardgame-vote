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
     * Debe llamarse dentro de la transacción del borrado, después de lock():
     * los recuentos son lecturas con bloqueo, que ven lo último confirmado
     * (también lo que otra petición estaba guardando y ha tenido que
     * esperar) y no una instantánea anterior.
     *
     * @return list<string>
     */
    public static function blockers(int $userId): array
    {
        $count = fn (string $table, string $column) => DB::table($table)->where($column, $userId)->sharedLock()->count();
        $counts = [
            ['jugador', 'jugadores', $count('players', 'created_by')],
            ['partida', 'partidas', $count('plays', 'created_by')],
            ['sesión', 'sesiones', $count('meetups', 'created_by')],
            ['votación', 'votaciones', $count('polls', 'created_by')],
            ['juego en tus colecciones', 'juegos en tus colecciones', self::collectionItems($userId)],
            ['juego en «Me apetece jugar»', 'juegos en «Me apetece jugar»', $count('game_wishlist_items', 'user_id')],
            ['juego en «Futuras compras»', 'juegos en «Futuras compras»', $count('bgg_purchase_candidates', 'user_id')],
        ];

        $blockers = [];
        foreach ($counts as [$one, $many, $count]) {
            if ($count > 0) {
                $blockers[] = $count.' '.($count === 1 ? $one : $many);
            }
        }

        return $blockers;
    }

    /**
     * Bloquea la cuenta y sus colecciones hasta el final de la transacción.
     *
     * Lo que cuelga directamente de la cuenta (jugadores, partidas…) espera
     * a la fila del usuario. Los juegos de una colección cuelgan de la
     * colección, no del usuario: sin bloquearlas, un juego añadido a la vez
     * se borraba en cascada con la cuenta sin que nadie lo viera.
     */
    public static function lock(int $userId): void
    {
        DB::table('users')->where('id', $userId)->lockForUpdate()->first();
        DB::table('game_collections')->where('created_by', $userId)->orderBy('id')->lockForUpdate()->pluck('id');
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

        return DB::table('game_collection_game')->whereIn('game_collection_id', $collections)->sharedLock()->count()
            + DB::table('game_collection_expansion')->whereIn('game_collection_id', $collections)->sharedLock()->count();
    }
}
