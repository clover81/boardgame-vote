<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int|null $created_by
 * @property string $name
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $creator
 * @property-read Collection<int, Play> $plays
 */
class Player extends Model
{
    public const COLORS = [
        'violet', 'pink', 'yellow', 'teal', 'blue', 'green', 'orange', 'red',
        'indigo', 'sky', 'cyan', 'lime', 'brown', 'maroon', 'fuchsia', 'coral',
    ];

    protected $fillable = [
        'created_by',
        'name',
        'color',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /** @return BelongsToMany<Play, $this> */
    public function plays(): BelongsToMany
    {
        return $this->belongsToMany(
            Play::class,
            'play_player'
        )->withTimestamps();
    }
}
