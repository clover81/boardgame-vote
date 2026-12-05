<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MeetupInvitation extends Model
{
    public const ANSWERS = [
        'yes',
        'no',
        'maybe',
    ];

    protected $fillable = [
        'player_id',
        'display_name',
        'color',
        'first_game',
        'second_game',
        'dinner',
        'comment',
        'responded_at',
    ];

    protected $hidden = [
        'response_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'meetup_id' => 'integer',
            'player_id' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Meetup, $this> */
    public function meetup(): BelongsTo
    {
        return $this->belongsTo(Meetup::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function hasResponded(): bool
    {
        return $this->responded_at !== null;
    }

    /** @return BelongsToMany<Game, $this> */
    public function suggestedGames(): BelongsToMany
    {
        return $this->belongsToMany(Game::class, 'meetup_game_suggestions')
            ->withPivot('meetup_slot');
    }
}
