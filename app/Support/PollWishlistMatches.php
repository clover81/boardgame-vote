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
     * @return array{shared_lists: int, own_list: bool, matches: list<array{game_id: int, interested: int}>}
     */
    public static function for(User $organizer, Collection $collectionIds, Collection $playerIds): array
    {
        $userId = (int) $organizer->id;
        $playerIds = $playerIds->map(fn ($id): int => (int) $id)->unique()->values();
        $userIds = self::sharedListOwners($organizer, $playerIds);
        $players = $playerIds->count();
        // La lista propia del organizador cuenta aunque no la comparta: los
        // textos la distinguen de las que comparten sus amigos.
        $ownList = in_array($userId, $userIds, true);

        if ($userIds === [] || $collectionIds->isEmpty()) {
            return ['shared_lists' => count($userIds), 'own_list' => $ownList, 'matches' => []];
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
                ->where('games.is_active', true)
                // Igual que la preparación: solo juegos compatibles con
                // el número de participantes.
                ->where('games.min_players', '<=', $players)
                ->where('games.max_players', '>=', $players))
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

        return ['shared_lists' => count($userIds), 'own_list' => $ownList, 'matches' => $matches];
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
    /**
     * Cuentas cuya lista cuenta para estos participantes, sin repetir:
     *  - la del organizador, solo si su jugador («¿Eres tú?») está elegido;
     *  - la de cada amigo cuyo jugador tenga una única cuenta enlazada, con
     *    el correo verificado y que haya decidido compartirla.
     * Una consulta para todos los participantes, como la ficha del jugador.
     *
     * @param  Collection<int, int>  $playerIds
     * @return list<int>
     */
    private static function sharedListOwners(User $organizer, Collection $playerIds): array
    {
        $selfPlayerId = $organizer->self_player_id !== null ? (int) $organizer->self_player_id : null;
        $owners = $selfPlayerId !== null && $playerIds->contains($selfPlayerId) ? [(int) $organizer->id] : [];
        $friendPlayerIds = $playerIds->reject(fn (int $id): bool => $id === $selfPlayerId);

        if ($friendPlayerIds->isNotEmpty()) {
            User::query()
                ->whereIntegerInRaw('profile_player_id', $friendPlayerIds->all())
                ->get(['id', 'profile_player_id', 'email_verified_at', 'share_wishlist'])
                ->groupBy('profile_player_id')
                // Con más de una cuenta enlazada no se sabe de quién es la lista.
                ->filter(fn (Collection $accounts): bool => $accounts->count() === 1)
                ->map(fn (Collection $accounts): User => $accounts->first())
                ->filter(fn (User $account): bool => $account->share_wishlist
                    && $account->hasVerifiedEmail()
                    && (int) $account->id !== (int) $organizer->id)
                ->each(function (User $account) use (&$owners): void {
                    $owners[] = (int) $account->id;
                });
        }

        $owners = array_values(array_unique($owners));
        sort($owners);

        return $owners;
    }
}
