<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Franja en la que un participante puede (yes) o quizá puede (maybe), dentro
 * del horario de un día propuesto. Instantes en UTC.
 *
 * @property int $id
 * @property int $availability_participant_id
 * @property int $availability_window_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $state
 */
class AvailabilityRange extends Model
{
    public const STATES = ['yes', 'maybe'];

    protected $fillable = [
        'availability_window_id',
        'starts_at',
        'ends_at',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'availability_participant_id' => 'integer',
            'availability_window_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AvailabilityParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(AvailabilityParticipant::class, 'availability_participant_id');
    }

    /** @return BelongsTo<AvailabilityWindow, $this> */
    public function window(): BelongsTo
    {
        return $this->belongsTo(AvailabilityWindow::class, 'availability_window_id');
    }
}
