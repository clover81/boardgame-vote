<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $game_id
 * @property int|null $bgg_id
 * @property string $name
 * @property string|null $image_url
 * @property string|null $bgg_url
 * @property string|null $youtube_url
 * @property string|null $notes
 * @property bool $is_active
 * @property bool $is_informational
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Game $game
 * @property-read Collection<int, Play> $plays
 */
class Expansion extends Model
{
    protected $fillable = [
        'game_id',
        'bgg_id',
        'name',
        'image_url',
        'bgg_url',
        'youtube_url',
        'notes',
        'is_active',
        'is_informational',
    ];

    /** BGG usa las dos rutas para una misma expansión. */
    public static function matchesBggUrl(string $url, int $bggId): bool
    {
        $parts = parse_url($url);

        return $bggId > 0
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && in_array(strtolower($parts['host'] ?? ''), ['boardgamegeek.com', 'www.boardgamegeek.com'], true)
            && preg_match("~^/(?:boardgame|boardgameexpansion)/{$bggId}(?:/|$)~", $parts['path'] ?? '') === 1;
    }

    /**
     * @param  Builder<Expansion>  $query
     * @param  list<int>  $collectionIds
     * @return Builder<Expansion>
     */
    public function scopeForCatalog(Builder $query, array $collectionIds): Builder
    {
        return $query
            ->select([
                'expansions.id',
                'expansions.game_id',
                'expansions.name',
                'expansions.image_url',
                'expansions.bgg_url',
                'expansions.youtube_url',
            ])
            ->where('expansions.is_active', true)
            // Visibles: las de colecciones permitidas y las informativas que no
            // están en ninguna colección. Una expansión retirada de todas sus
            // colecciones no es informativa y sigue oculta.
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $informational) => $informational
                    ->where('expansions.is_informational', true)
                    ->whereNotExists(fn ($association) => $association
                        ->selectRaw('1')
                        ->from('game_collection_expansion')
                        ->whereColumn('expansion_id', 'expansions.id')))
                ->orWhereExists(fn ($association) => $association
                    ->selectRaw('1')
                    ->from('game_collection_expansion')
                    ->whereColumn('expansion_id', 'expansions.id')
                    ->whereIn('game_collection_id', $collectionIds)))
            ->orderBy('expansions.name');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'bgg_id' => 'integer',
            'is_active' => 'boolean',
            'is_informational' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Juego base
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Partidas jugadas con esta expansión
    |--------------------------------------------------------------------------
    */

    /** @return HasMany<Play, $this> */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }
}
