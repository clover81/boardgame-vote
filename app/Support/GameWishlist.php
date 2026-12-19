<?php

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * «Me apetece jugar»: lista privada de cada cuenta. Cada contexto (catálogo
 * público, colección de un amigo o quedada) decide qué juegos son accesibles;
 * aquí solo se lee o se cambia la lista dentro de ese conjunto.
 */
final class GameWishlist
{
    public const TABLE = 'game_wishlist_items';

    public const IMPORT_LIMIT = 200;

    // Cabecera con la cuenta que la página cree tener. No identifica a
    // nadie: si no coincide con la sesión, la petición se rechaza.
    public const ACCOUNT_HEADER = 'X-Clover-Account';

    /**
     * Momento del servidor, en microsegundos, en el que se leen o cambian
     * los datos. La página lo usa para no dejar que datos antiguos (del
     * historial o de una respuesta más lenta) pisen otros más recientes.
     */
    public static function stamp(): int
    {
        return (int) round(microtime(true) * 1_000_000);
    }

    /** @return Builder<Game> */
    public static function catalogGames(User $owner): Builder
    {
        return Game::query()->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $owner->id)
                ->where('game_collections.is_public', true));
    }

    /**
     * Juegos guardados por la cuenta entre los que muestra el contexto.
     *
     * @param  Builder<Game>|iterable<int>  $visible
     * @return list<int>
     */
    public static function savedAmong(User $user, Builder|iterable $visible): array
    {
        $query = DB::table(self::TABLE)->where('user_id', $user->id);

        if ($visible instanceof Builder) {
            $query->whereIn('game_id', $visible->select('games.id'));
        } else {
            $ids = collect($visible)->map(fn ($id) => (int) $id)->unique()->values()->all();
            if ($ids === []) {
                return [];
            }
            $query->whereIntegerInRaw('game_id', $ids);
        }

        return array_values($query
            ->orderBy('game_id')
            ->pluck('game_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /**
     * Datos de la página: la dirección de la lista y, con sesión, los juegos
     * guardados entre los visibles. Sin sesión, la lista vive en el dispositivo.
     *
     * @param  Builder<Game>|iterable<int>  $visible
     * @return array{url: string, ids: list<int>|null, at: int}
     */
    public static function props(?User $user, string $url, Builder|iterable $visible): array
    {
        // Antes de leer: una escritura posterior siempre tendrá un momento mayor.
        $at = self::stamp();

        return [
            'url' => $url,
            'ids' => $user === null ? null : self::savedAmong($user, $visible),
            'at' => $at,
        ];
    }

    /**
     * Añadir es idempotente: un juego ya guardado no cambia ni se duplica.
     *
     * @param  Builder<Game>  $accessible
     */
    public static function add(User $user, Builder $accessible, int $game): bool
    {
        if (! (clone $accessible)->whereKey($game)->exists()) {
            return false;
        }

        self::insert($user, [$game]);

        return true;
    }

    // Quitar también es idempotente y no revela si el juego existe.
    public static function remove(User $user, int $game): void
    {
        DB::table(self::TABLE)
            ->where('user_id', $user->id)
            ->where('game_id', $game)
            ->delete();
    }

    /**
     * Importar la lista local del dispositivo: solo los juegos accesibles en
     * este contexto. Los ya guardados cuentan como importados.
     *
     * @param  Builder<Game>  $accessible
     * @param  list<int>  $ids
     * @return array{imported: list<int>, rejected: list<int>, at: int}
     */
    public static function import(User $user, Builder $accessible, array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $valid = $ids === [] ? [] : array_values((clone $accessible)
            ->whereIntegerInRaw('games.id', $ids)
            ->pluck('games.id')
            ->map(fn ($id) => (int) $id)
            ->all());

        self::insert($user, $valid);
        sort($valid);

        return [
            'imported' => $valid,
            'rejected' => array_values(array_diff($ids, $valid)),
            'at' => self::stamp(),
        ];
    }

    /** @param  list<int>  $games */
    private static function insert(User $user, array $games): void
    {
        if ($games === []) {
            return;
        }

        $now = now();
        DB::table(self::TABLE)->insertOrIgnore(array_map(fn (int $game) => [
            'user_id' => $user->id,
            'game_id' => $game,
            'created_at' => $now,
            'updated_at' => $now,
        ], $games));
    }
}
