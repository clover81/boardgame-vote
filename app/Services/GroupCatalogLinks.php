<?php

namespace App\Services;

use App\Models\Game;
use App\Models\User;

class GroupCatalogLinks
{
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
