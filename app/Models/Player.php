<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $created_by
 * @property string $name
 * @property bool $is_active
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property CarbonInterface|null $email_unsubscribed_at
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
        'contact_email',
        'contact_phone',
        'email_unsubscribed_at',
        'is_active',
        'submission_key',
    ];

    /**
     * El contacto es privado del organizador: nunca viaja al serializar un
     * jugador (por ejemplo, en páginas que ven otros miembros del grupo).
     * Quien lo necesite lo pide de forma explícita con only().
     */
    protected $hidden = [
        'alerts_token_hash',
        'contact_email',
        'contact_phone',
        'email_unsubscribed_at',
        'submission_key',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'is_active' => 'boolean',
            'email_unsubscribed_at' => 'datetime',
        ];
    }

    /** Correo al que se pueden enviar avisos ahora mismo, si lo hay. */
    public function notifiableEmail(): ?string
    {
        return $this->contact_email !== null && $this->email_unsubscribed_at === null
            ? $this->contact_email
            : null;
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /** @return HasMany<PushSubscription, $this> */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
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
