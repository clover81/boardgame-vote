<?php

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use App\Support\GameWishlist;

class GroupCatalogLinks
{
    /** @return array{browse_url: string, wishlist_url: string}|null */
    public function forCatalog(int $ownerId): ?array
    {
        $owner = User::query()->whereKey($ownerId)->first(['id', 'catalog_share_token']);
        $token = $owner?->catalog_share_token;

        if ($owner === null || ! is_string($token) || $token === '' || ! GameWishlist::catalogGames($owner)->exists()) {
            return null;
        }

        return [
            'browse_url' => route('catalog.public', ['token' => $token], false),
            'wishlist_url' => route('catalog.public', [
                'token' => $token,
                'view' => 'filtered',
                'lista' => 'me-apetece',
                'panel' => 'closed',
            ], false),
        ];
    }

    /**
     * Only link games that are already available in the owner's public catalog.
     * The catalog controller rechecks visibility when the link is opened.
     *
     * @param  array<int, int>  $gameIds
     * @return array<int, string>
     */
    public function forGames(int $ownerId, array $gameIds): array
    {
        if ($gameIds === []) {
            return [];
        }

        $token = User::query()->whereKey($ownerId)->value('catalog_share_token');

        if (! is_string($token) || $token === '') {
            return [];
        }

        return Game::query()
            ->whereIn('games.id', array_unique($gameIds))
            ->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $ownerId)
                ->where('game_collections.is_public', true))
            ->pluck('games.id')
            ->mapWithKeys(fn ($id) => [(int) $id => route('catalog.games.show', [
                'token' => $token,
                'game' => $id,
            ], false)])
            ->all();
    }
}
