<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read CarbonImmutable|null $response_deadline_at
 * @property-write DateTimeInterface|string|null $response_deadline_at
 * @property CarbonImmutable|null $attendance_reminder_sent_at
 * @property CarbonImmutable|null $day_reminder_sent_at
 * @property CarbonImmutable|null $play_reminder_sent_at
 * @property CarbonImmutable|null $opened_at
 * @property-read CarbonImmutable $starts_on
 * @property-write DateTimeInterface|string $starts_on
 */
class Meetup extends Model
{
    public const STATUSES = [
        'draft',
        'open',
        'closed',
        'cancelled',
    ];

    protected $fillable = [
        'created_by',
        'name',
        'starts_on',
        'timezone',
        'first_game_time',
        'has_second_game',
        'second_game_time',
        'has_dinner',
        'dinner_time',
        'skip_voting',
        'description',
        'response_deadline_at',
        'status',
        'notify_by_email',
        'submission_key',
    ];

    protected $hidden = [
        'public_token',
        'submission_key',
    ];

    protected $attributes = [
        'status' => 'draft',
        'timezone' => 'Europe/Madrid',
        'has_second_game' => false,
        'has_dinner' => false,
        'skip_voting' => false,
        'notify_by_email' => true,
    ];

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'starts_on' => 'date',
            'response_deadline_at' => 'datetime',
            'attendance_reminder_sent_at' => 'datetime',
            'day_reminder_sent_at' => 'datetime',
            'play_reminder_sent_at' => 'datetime',
            'opened_at' => 'datetime',
            'has_second_game' => 'boolean',
            'has_dinner' => 'boolean',
            'skip_voting' => 'boolean',
            'notify_by_email' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Con un plazo nuevo se vuelve a recordar a quien siga sin responder.
        static::saving(function (Meetup $meetup) {
            if ($meetup->exists && $meetup->isDirty('response_deadline_at')) {
                $meetup->attendance_reminder_sent_at = null;
            }

            // Desde que se envía la invitación cuenta el recordatorio sin plazo.
            if ($meetup->isDirty('status') && $meetup->status === 'open' && $meetup->opened_at === null) {
                $meetup->opened_at = now();
            }

            // Si cambia el día, los avisos de ese día y del siguiente vuelven a salir.
            if ($meetup->exists && $meetup->isDirty('starts_on')) {
                $meetup->day_reminder_sent_at = null;
                $meetup->play_reminder_sent_at = null;
            }
        });

        static::creating(function (Meetup $meetup) {
            if (! $meetup->public_token) {
                $meetup->public_token = bin2hex(random_bytes(32));
            }
        });
    }

    /**
     * Orden de las sesiones en toda la app: por día y, el mismo día, por la
     * hora de la primera partida (las que no tienen hora, al final); el id
     * deja el orden estable. Con latestFirst, de la más reciente a la más
     * antigua (historial).
     *
     * @param  Builder<Meetup>  $query
     */
    public function scopeChronological(Builder $query, bool $latestFirst = false): void
    {
        $direction = $latestFirst ? 'desc' : 'asc';

        $query->orderBy('starts_on', $direction)
            ->orderByRaw('first_game_time is null')
            ->orderBy('first_game_time', $direction)
            ->orderBy('id', $direction);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<MeetupInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(MeetupInvitation::class);
    }

    /** @return HasMany<Poll, $this> */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    /** El día de la sesión ya pasó (en su zona horaria). */
    public function hasPassed(): bool
    {
        return $this->starts_on->toDateString() < now($this->timezone)->toDateString();
    }

    public function acceptsResponses(): bool
    {
        return $this->status === 'open' && $this->responseWindowIssue() === null;
    }

    /** @return 'past'|'expired'|'no_guests'|null */
    public function openingIssue(bool $hasInvitations): ?string
    {
        return $this->responseWindowIssue() ?? ($hasInvitations ? null : 'no_guests');
    }

    /** @return 'past'|'expired'|null */
    private function responseWindowIssue(): ?string
    {
        if (now($this->timezone)->toDateString() > $this->starts_on->toDateString()) {
            return 'past';
        }

        return $this->response_deadline_at !== null && now()->greaterThanOrEqualTo($this->response_deadline_at)
            ? 'expired'
            : null;
    }
}
