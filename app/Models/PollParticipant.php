<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PollParticipant extends Model
{
    protected $fillable = [
        'poll_id',
        'player_id',
        'display_name',
        'vote_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (PollParticipant $participant) {
            if (! empty($participant->vote_token)) {
                return;
            }

            do {
                $token = Str::random(40);
            } while (
                static::where(
                    'vote_token',
                    $token
                )->exists()
            );

            $participant->vote_token = $token;
        });
    }

    /** @return BelongsTo<Poll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(
            Vote::class,
            'poll_participant_id'
        );
    }

    /**
     * @param  Builder<PollParticipant>  $query
     * @return Builder<PollParticipant>
     */
    public function scopeWithCompletedVote(Builder $query, int $requiredPositions): Builder
    {
        if ($requiredPositions < 1) {
            return $query->whereRaw('1 = 0');
        }

        // Cada posición es única por participante.
        return $query->whereHas(
            'votes',
            fn (Builder $votes) => $votes->whereBetween('position', [1, $requiredPositions]),
            '=',
            $requiredPositions,
        );
    }
}
