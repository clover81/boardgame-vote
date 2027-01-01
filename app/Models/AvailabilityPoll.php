<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Consulta de disponibilidad: «Buscar fecha entre todos». Independiente de
 * las sesiones mientras no hay fecha; al elegir una opción se convierte en
 * una sesión ordinaria (meetup_id).
 *
 * @property int $id
 * @property int $created_by
 * @property string $status
 * @property int $revision
 * @property int $slot_minutes
 * @property int|null $min_duration_minutes
 * @property int|null $meetup_id
 * @property CarbonImmutable|null $responses_close_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $converted_at
 * @property CarbonImmutable|null $reminder_sent_at
 * @property CarbonImmutable|null $closed_notice_sent_at
 */
class AvailabilityPoll extends Model
{
    public const STATUSES = ['open', 'closed', 'converted', 'cancelled'];

    public const PURPOSES = ['meetup'];

    protected $fillable = [
        'created_by',
        'purpose',
        'name',
        'description',
        'timezone',
        'min_duration_minutes',
        'slot_minutes',
        'status',
        'responses_close_at',
        'submission_key',
    ];

    protected $hidden = [
        'public_token',
        'submission_key',
    ];

    protected $attributes = [
        'purpose' => 'meetup',
        'timezone' => 'Europe/Madrid',
        'slot_minutes' => 30,
        'status' => 'open',
        'revision' => 1,
    ];

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'min_duration_minutes' => 'integer',
            'slot_minutes' => 'integer',
            'revision' => 'integer',
            'meetup_id' => 'integer',
            'responses_close_at' => 'datetime',
            'closed_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'closed_notice_sent_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AvailabilityPoll $poll) {
            if (! $poll->public_token) {
                $poll->public_token = bin2hex(random_bytes(32));
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Meetup, $this> */
    public function meetup(): BelongsTo
    {
        return $this->belongsTo(Meetup::class);
    }

    /** @return HasMany<AvailabilityWindow, $this> */
    public function windows(): HasMany
    {
        return $this->hasMany(AvailabilityWindow::class)->orderBy('starts_at');
    }

    /** @return HasMany<AvailabilityParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(AvailabilityParticipant::class)
            ->orderByDesc('is_organizer')
            ->orderBy('display_name')
            ->orderBy('id');
    }

    /**
     * Se aceptan respuestas: abierta, sin plazo vencido y con alguna franja
     * por terminar. Sin plazo explícito, la consulta termina con su último
     * día: no tiene sentido marcar disponibilidad para fechas pasadas.
     *
     * Es la misma regla que el ámbito acceptingResponses() para las listas.
     */
    public function acceptsResponses(): bool
    {
        return $this->status === 'open'
            && ($this->responses_close_at === null || $this->responses_close_at->isFuture())
            && $this->hasUpcomingWindows();
    }

    /** Queda alguna franja por terminar (usa los días ya cargados si los hay). */
    public function hasUpcomingWindows(): bool
    {
        if ($this->relationLoaded('windows')) {
            return $this->windows->contains(fn (AvailabilityWindow $window) => $window->ends_at->isFuture());
        }

        return $this->windows()->where('ends_at', '>', now())->exists();
    }

    /**
     * Consultas que aceptan respuestas ahora: la regla de acceptsResponses()
     * en SQL.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function acceptingResponses(Builder $query): void
    {
        $query->where('status', 'open')
            ->where(fn (Builder $deadline) => $deadline->whereNull('responses_close_at')->orWhere('responses_close_at', '>', now()))
            ->whereHas('windows', fn (Builder $windows) => $windows->where('ends_at', '>', now()));
    }

    /** Abierta con el plazo vencido cuenta ya como cerrada, aunque el programador no haya pasado. */
    public function effectiveStatus(): string
    {
        return $this->status === 'open' && ! $this->acceptsResponses() ? 'closed' : $this->status;
    }

    /** Ya tiene una sesión creada a partir de ella (que sigue existiendo). */
    public function isConverted(): bool
    {
        return $this->status === 'converted' && $this->meetup_id !== null;
    }
}
