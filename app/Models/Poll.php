<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property-read Play|null $play
 * @property CarbonInterface|null $voting_deadline_at
 * @property CarbonInterface|null $voting_reminder_sent_at
 * @property CarbonInterface|null $opened_at
 * @property CarbonInterface|null $voting_deadline_notified_at
 */
class Poll extends Model
{
    protected $fillable = [
        'created_by',
        'name',
        'token',
        'status',
        'single_choice',
        'ranking_slots',
        'scoring_version',
        'parent_poll_id',
        'tie_break_for_poll_id',
        'tie_break_draw_winner_game_id',
        'tie_break_drawn_at',
        'submission_key',
        'planned_second_game',
        'meetup_id',
        'meetup_slot',
        'voting_deadline_at',
    ];

    /** Regla de desempate a puntos de las votaciones nuevas (ver PollDecision). */
    public const SCORING_VERSION = 2;

    protected $attributes = [
        'scoring_version' => self::SCORING_VERSION,
    ];

    protected $casts = [
        'single_choice' => 'boolean',
        'ranking_slots' => 'integer',
        'scoring_version' => 'integer',
        'parent_poll_id' => 'integer',
        'tie_break_for_poll_id' => 'integer',
        'tie_break_draw_winner_game_id' => 'integer',
        'tie_break_drawn_at' => 'datetime',
        'planned_second_game' => 'boolean',
        'meetup_id' => 'integer',
        'meetup_slot' => 'integer',
        'voting_deadline_at' => 'datetime',
        'voting_reminder_sent_at' => 'datetime',
        'opened_at' => 'datetime',
        'voting_deadline_notified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Con un plazo nuevo se vuelve a recordar y a avisar si hace falta.
        static::saving(function (Poll $poll) {
            if ($poll->exists && $poll->isDirty('voting_deadline_at')) {
                $poll->voting_reminder_sent_at = null;
                $poll->voting_deadline_notified_at = null;
            }

            // Cada vez que se abre cuenta desde cero el recordatorio sin plazo.
            if ($poll->isDirty('status') && $poll->status === 'open') {
                $poll->opened_at = now();
                $poll->voting_reminder_sent_at = null;
            }
        });
    }

    public static function suggestedRankingSlots(
        int $participantCount,
        int $candidateCount
    ): int {
        if ($candidateCount <= 2) {
            return 1;
        }

        if (
            ($candidateCount >= 5 && $participantCount >= 5) ||
            ($candidateCount >= 6 && $participantCount >= 4)
        ) {
            return 3;
        }

        return 2;
    }

    public function requiredVoteCount(int $candidateCount): int
    {
        $slots = $this->ranking_slots
            ?? ($this->single_choice ? 1 : 2);

        return min(max(1, (int) $slots), max(0, $candidateCount));
    }

    public function votePoints(
        int $firstVotes,
        int $secondVotes,
        int $thirdVotes = 0
    ): int {
        if ($this->ranking_slots !== null) {
            return match ((int) $this->ranking_slots) {
                1 => $firstVotes,
                2 => ($firstVotes * 2) + $secondVotes,
                3 => ($firstVotes * 3) + ($secondVotes * 2) + $thirdVotes,
                default => throw new \InvalidArgumentException(
                    'Número de preferencias no válido.'
                ),
            };
        }

        // Compatibilidad con las votaciones antiguas.
        return $this->single_choice
            ? $firstVotes
            : ($firstVotes * 2) + $secondVotes;
    }

    /** @return 1|2|null */
    public function meetupSessionPosition(): ?int
    {
        if ($this->meetup_id === null) {
            return null;
        }

        if ($this->meetup_slot === 2) {
            return 2;
        }

        if ($this->meetup_slot !== 1) {
            return null;
        }

        $meetup = $this->meetup;

        return $meetup?->has_second_game
            && (int) $meetup->created_by === (int) $this->created_by
            ? 1
            : null;
    }

    /** @return BelongsTo<Meetup, $this> */
    public function meetup(): BelongsTo
    {
        return $this->belongsTo(Meetup::class);
    }

    /** @return Builder<Poll> */
    public function otherMeetupPollQuery(int $position): Builder
    {
        return self::query()
            ->where('created_by', $this->created_by)
            ->where('meetup_id', $this->meetup_id)
            ->where('meetup_slot', 3 - $position);
    }

    /** @return BelongsTo<Poll, $this> */
    public function firstGamePoll(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_poll_id');
    }

    /** @return HasOne<Poll, $this> */
    public function secondGamePoll(): HasOne
    {
        return $this->hasOne(self::class, 'parent_poll_id');
    }

    /** @return HasOne<Poll, $this> */
    public function tieBreakPoll(): HasOne
    {
        return $this->hasOne(self::class, 'tie_break_for_poll_id');
    }

    /** @return BelongsTo<Poll, $this> */
    public function originalPoll(): BelongsTo
    {
        return $this->belongsTo(self::class, 'tie_break_for_poll_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /** @return HasMany<PollParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(
            PollParticipant::class
        );
    }

    /** @return HasMany<PollCandidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(
            PollCandidate::class
        );
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** @return HasOne<Play, $this> */
    public function play(): HasOne
    {
        return $this->hasOne(Play::class);
    }

    /** @return HasMany<Play, $this> */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /** @return BelongsToMany<GameCollection, $this> */
    public function gameCollections(): BelongsToMany
    {
        return $this
            ->belongsToMany(
                GameCollection::class,
                'poll_game_collection'
            )
            ->withTimestamps();
    }
}
