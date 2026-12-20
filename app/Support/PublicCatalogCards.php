<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PublicCatalogCards
{
    /**
     * La misma tarjeta en el catálogo compartido y las propuestas de una quedada.
     * El contexto aporta su consulta autorizada; las colecciones también se
     * limitan a las públicas del organizador.
     *
     * @param  Builder<Game>  $games
     * @return Collection<int, covariant array<string, mixed>>
     */
    public static function from(Builder $games, int $ownerId): Collection
    {
        return $games
            ->with([
                'idealPlayerCounts:id,game_id,player_count',
                'collections' => fn ($query) => $query
                    ->select(['game_collections.id', 'game_collections.name'])
                    ->where('game_collections.created_by', $ownerId)
                    ->where('game_collections.is_public', true)
                    ->orderBy('game_collections.name'),
            ])
            ->orderBy('name')
            ->get(Game::CATALOG_CARD_COLUMNS)
            ->map(fn (Game $game) => [
                'id' => $game->id,
                'name' => $game->name,
                'image_url' => $game->image_url,
                ...$game->catalogPlayerRange(),
                'min_playtime' => $game->min_playtime,
                'max_playtime' => $game->max_playtime,
                'complexity' => $game->ratedComplexity(),
                'game_mode' => $game->game_mode,
                'game_modes' => $game->game_modes
                    ?? ($game->game_mode ? [$game->game_mode] : []),
                'short_description' => $game->short_description,
                'bgg_url' => $game->bgg_url,
                'youtube_url' => $game->youtube_url,
                'collections' => $game->collections
                    ->map(fn ($collection) => [
                        'id' => $collection->id,
                        'name' => $collection->name,
                    ])
                    ->values(),
            ])
            ->values();
    }
}
