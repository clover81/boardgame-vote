<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $calendar_token
 * @property string|null $calendar_token_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'calendar_token', 'calendar_token_hash'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'self_player_id' => 'integer',
            'share_wishlist' => 'boolean',
            'calendar_token' => 'encrypted',
        ];
    }

    /**
     * Jugador que representa a esta cuenta en una colección ajena.
     * Solo se asigna de forma explícita y administrativa; nunca por nombre.
     *
     * @return BelongsTo<Player, $this>
     */
    public function profilePlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'profile_player_id');
    }

    /**
     * Jugador de su propia colección que es esta persona: con él se apunta
     * y vota en sus sesiones como un invitado más.
     *
     * @return BelongsTo<Player, $this>
     */
    public function selfPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'self_player_id');
    }

    /**
     * Móviles donde la cuenta activó las notificaciones.
     *
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** @return HasMany<GameCollection, $this> */
    public function gameCollections(): HasMany
    {
        return $this->hasMany(
            GameCollection::class,
            'created_by'
        );
    }

    public function canEditSharedCatalog(): bool
    {
        return $this->id === (int) config('auth.catalog_admin_user_id');
    }
}
