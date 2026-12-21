<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lo que le apetece jugar a un jugador, para su ficha: los juegos que ha
 * propuesto en las sesiones del organizador (ya los ve en cada sesión) y su
 * lista «Me apetece jugar», solo si él la comparte desde su cuenta.
 */
class PlayerGameInterests
{
    private const PROPOSALS = 8;

    private const WISHLIST = 24;

    /**
     * @return array{
     *     proposals: list<array{id: int, name: string, image_url: string|null, can_view: bool, times: int, last_on: string}>,
     *     wishlist: array{shared: bool, total: int, games: list<array{id: int, name: string, image_url: string|null, can_view: bool}>}|null
     * }
     */
    public static function for(Player $player, int $ownerId, ?User $account): array
    {
        return [
            'proposals' => self::proposals($player, $ownerId),
            'wishlist' => self::wishlist($account, $ownerId),
        ];
    }

    /** @return list<array{id: int, name: string, image_url: string|null, can_view: bool, times: int, last_on: string}> */
    private static function proposals(Player $player, int $ownerId): array
    {
        $rows = DB::table('meetup_game_suggestions')
            ->join('meetup_invitations', 'meetup_invitations.id', '=', 'meetup_game_suggestions.meetup_invitation_id')
            ->join('meetups', 'meetups.id', '=', 'meetup_invitations.meetup_id')
            ->where('meetup_invitations.player_id', $player->id)
            ->where('meetups.created_by', $ownerId)
            ->groupBy('meetup_game_suggestions.game_id')
            ->select('meetup_game_suggestions.game_id')
            ->selectRaw('COUNT(DISTINCT meetups.id) AS times, MAX(meetups.starts_on) AS last_on')
            ->orderByDesc('times')
            ->orderByDesc('last_on')
            ->orderBy('meetup_game_suggestions.game_id')
            ->limit(self::PROPOSALS)
            ->get();

        $games = self::games($rows->pluck('game_id')->map(fn ($id) => (int) $id)->all(), $ownerId);

        return array_values($rows
            ->filter(fn ($row) => isset($games[(int) $row->game_id]))
            ->map(fn ($row) => [
                ...$games[(int) $row->game_id],
                'times' => (int) $row->times,
                'last_on' => substr((string) $row->last_on, 0, 10),
            ])
            ->all());
    }

    /** @return array{shared: bool, total: int, games: list<array{id: int, name: string, image_url: string|null, can_view: bool}>}|null */
    private static function wishlist(?User $account, int $ownerId): ?array
    {
        // Sin cuenta, su lista vive solo en su móvil.
        if ($account === null) {
            return null;
        }

        if (! $account->share_wishlist) {
            return ['shared' => false, 'total' => 0, 'games' => []];
        }

        $items = DB::table('game_wishlist_items')
            ->where('user_id', $account->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        $total = (clone $items)->count();
        $ids = $items->limit(self::WISHLIST)->pluck('game_id')->map(fn ($id) => (int) $id)->all();
        $games = self::games($ids, $ownerId);

        return [
            'shared' => true,
            'total' => $total,
            'games' => array_values(array_filter(array_map(fn (int $id) => $games[$id] ?? null, $ids))),
        ];
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, array{id: int, name: string, image_url: string|null, can_view: bool}>
     */
    private static function games(array $ids, int $ownerId): array
    {
        if ($ids === []) {
            return [];
        }

        return Game::query()
            ->whereKey($ids)
            ->select(['id', 'name', 'image_url'])
            // Enlaza a la ficha solo si el juego está en sus colecciones.
            ->withExists(['collections as can_view' => fn ($collections) => $collections
                ->where('game_collections.created_by', $ownerId)])
            ->get()
            ->mapWithKeys(fn (Game $game) => [(int) $game->id => [
                'id' => (int) $game->id,
                'name' => $game->name,
                'image_url' => $game->image_url,
                'can_view' => (bool) $game->getAttribute('can_view'),
            ]])
            ->all();
    }
}
