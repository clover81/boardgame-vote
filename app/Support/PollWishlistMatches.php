<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Coincidencias de «Me apetece jugar» entre los participantes de una
 * votación: cuántos tienen cada juego en su lista. Solo cuentan las listas
 * que cada amigo comparte (o la del propio organizador); una lista privada
 * no se cuenta ni se revela, y no tenerla no significa falta de interés.
 */
final class PollWishlistMatches
{
    /**
     * @param  Collection<int, int>  $collectionIds  Colecciones propias ya validadas.
     * @param  Collection<int, int>  $playerIds  Jugadores propios ya validados.
     * @return array{shared_lists: int, matches: list<array{game_id: int, interested: int}>}
     */
    public static function for(int $userId, Collection $collectionIds, Collection $playerIds): array
    {
        $userIds = self::sharedListOwners($userId, $playerIds);

        if ($userIds === [] || $collectionIds->isEmpty()) {
            return ['shared_lists' => count($userIds), 'matches' => []];
        }

        $matches = array_values(DB::table('game_wishlist_items')
            ->whereIntegerInRaw('game_wishlist_items.user_id', $userIds)
            // Solo juegos activos de las colecciones elegidas del organizador.
            ->whereExists(fn ($query) => $query
                ->from('game_collection_game')
                ->join('game_collections', 'game_collections.id', '=', 'game_collection_game.game_collection_id')
                ->join('games', 'games.id', '=', 'game_collection_game.game_id')
                ->whereColumn('game_collection_game.game_id', 'game_wishlist_items.game_id')
                ->where('game_collections.created_by', $userId)
                ->whereIntegerInRaw('game_collections.id', $collectionIds->all())
                ->where('games.is_active', true))
            ->groupBy('game_wishlist_items.game_id')
            ->select('game_wishlist_items.game_id')
            ->selectRaw('COUNT(DISTINCT game_wishlist_items.user_id) AS interested')
            ->orderBy('game_wishlist_items.game_id')
            ->get()
            ->map(fn ($row): array => [
                'game_id' => (int) $row->game_id,
                'interested' => (int) $row->interested,
            ])
            ->all());

        return ['shared_lists' => count($userIds), 'matches' => $matches];
    }

    /**
     * Cuentas cuya lista cuenta para estos jugadores: la única cuenta
     * enlazada a cada jugador (como en su ficha), si la comparte o es la
     * del organizador. Una cuenta solo puede enlazar un jugador, así que no
     * hay listas repetidas.
     *
     * @param  Collection<int, int>  $playerIds
     * @return list<int>
     */
    private static function sharedListOwners(int $userId, Collection $playerIds): array
    {
        if ($playerIds->isEmpty()) {
            return [];
        }

        return array_values(User::query()
            ->whereIntegerInRaw('profile_player_id', $playerIds->unique()->all())
            ->get(['id', 'profile_player_id', 'share_wishlist'])
            ->groupBy('profile_player_id')
            // Con más de una cuenta enlazada no se sabe de quién es la lista.
            ->filter(fn (Collection $accounts): bool => $accounts->count() === 1)
            ->map(fn (Collection $accounts): User => $accounts->first())
            ->filter(fn (User $account): bool => $account->share_wishlist || (int) $account->id === $userId)
            ->map(fn (User $account): int => (int) $account->id)
            ->sort()
            ->all());
    }
}
