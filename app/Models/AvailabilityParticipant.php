<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quien responde a una consulta. Sin responder (responded_at null) es
 * «pendiente»; respondido sin franjas y con unavailable, «no puede ningún
 * día». Lo que no marcó, no puede.
 *
 * @property int $id
 * @property int $availability_poll_id
 * @property int|null $player_id
 * @property string $display_name
 * @property string|null $color
 * @property bool $is_organizer
 * @property bool $unavailable
 * @property bool $answered_by_organizer
 * @property int $version
 * @property CarbonImmutable|null $responded_at
 */
class AvailabilityParticipant extends Model
{
    protected $fillable = [
        'player_id',
        'display_name',
        'color',
        'is_organizer',
    ];

    protected $hidden = [
        'response_token_hash',
    ];

    protected $attributes = [
        'is_organizer' => false,
        'unavailable' => false,
        'answered_by_organizer' => false,
        'version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'availability_poll_id' => 'integer',
            'player_id' => 'integer',
            'is_organizer' => 'boolean',
            'unavailable' => 'boolean',
            'answered_by_organizer' => 'boolean',
            'version' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AvailabilityPoll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(AvailabilityPoll::class, 'availability_poll_id');
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return HasMany<AvailabilityRange, $this> */
    public function ranges(): HasMany
    {
        return $this->hasMany(AvailabilityRange::class)->orderBy('starts_at');
    }

    public function hasResponded(): bool
    {
        return $this->responded_at !== null;
    }
}
