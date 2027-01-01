<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Día propuesto por el organizador, con su horario. starts_at y ends_at son
 * instantes reales (UTC): el fin puede caer al día siguiente y, con el
 * cambio de hora, la duración no siempre coincide con la del reloj.
 *
 * @property int $id
 * @property int $availability_poll_id
 * @property CarbonImmutable $local_date
 * @property string $start_time
 * @property string $end_time
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 */
class AvailabilityWindow extends Model
{
    protected $fillable = [
        'local_date',
        'start_time',
        'end_time',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'availability_poll_id' => 'integer',
            'local_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AvailabilityPoll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(AvailabilityPoll::class, 'availability_poll_id');
    }

    /** @return HasMany<AvailabilityRange, $this> */
    public function ranges(): HasMany
    {
        return $this->hasMany(AvailabilityRange::class);
    }
}
