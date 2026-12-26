<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int|null $created_by
 * @property int|null $poll_id
 * @property int|null $meetup_id
 * @property string|null $submission_key
 * @property int $game_id
 * @property int|null $expansion_id
 * @property CarbonInterface $played_at
 * @property string|null $notes
 * @property string|null $team_result
 * @property string|null $team_score
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $creator
 * @property-read Poll|null $poll
 * @property-read Meetup|null $meetup
 * @property-read Game $game
 * @property-read Expansion|null $expansion
 * @property-read Collection<int, Player&object{pivot: Pivot&object{is_winner: bool|int|string, score: string|float|int|null}}> $players
 */
class Play extends Model
{
    protected $fillable = [
        'created_by',
        'poll_id',
        'meetup_id',
        'submission_key',
        'game_id',
        'expansion_id',
        'played_at',
        'notes',
        'team_result',
        'team_score',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'played_at' => 'date',
            'team_score' => 'decimal:2',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Usuario propietario del historial
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /** @return BelongsTo<Poll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /**
     * Sesión sin votación en la que se jugó (las de votación la sacan de
     * su votación).
     *
     * @return BelongsTo<Meetup, $this>
     */
    public function meetup(): BelongsTo
    {
        return $this->belongsTo(Meetup::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Juego base
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(
            Game::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Expansión utilizada
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Expansion, $this> */
    public function expansion(): BelongsTo
    {
        return $this->belongsTo(
            Expansion::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Jugadores participantes
    |--------------------------------------------------------------------------
    */

    /** El resultado del equipo prevalece sobre las marcas individuales antiguas. */
    public function isIndividualWinner(Player $participant): bool
    {
        return $this->team_result === null && (bool) data_get($participant, 'pivot.is_winner');
    }

    /**
     * El historial puede contener partidas antiguas vinculadas a la ronda auxiliar.
     *
     * @param  list<int>|null  $roundIds  Rondas ya consultadas en la ficha, o null al registrar.
     * @return Builder<Play>
     */
    public static function forPollRegistration(Poll $poll, ?array $roundIds = null): Builder
    {
        $rounds = $roundIds ?? Poll::query()
            ->where('created_by', $poll->created_by)
            ->where('tie_break_for_poll_id', $poll->id)
            ->select('id');

        return Play::query()
            ->where('created_by', $poll->created_by)
            ->where(fn ($query) => $query->where('poll_id', $poll->id)
                ->orWhereIn('poll_id', $rounds));
    }

    /** @return BelongsToMany<Player, $this> */
    public function players(): BelongsToMany
    {
        return $this
            ->belongsToMany(
                Player::class,
                'play_player'
            )
            ->withPivot('is_winner', 'score')
            ->withTimestamps();
    }
}
