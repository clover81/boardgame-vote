<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Permiso de un móvil para recibir notificaciones. Hay una fila por móvil,
 * que puede servir a la vez para los avisos de invitado (jugador) y para los
 * de una cuenta (usuario): así el mismo aviso no llega dos veces.
 *
 * @property int $id
 * @property int|null $player_id
 * @property int|null $user_id
 * @property int|null $account_declined_by
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token
 * @property string $content_encoding
 * @property string|null $user_agent
 * @property Carbon|null $last_delivered_at
 */
class PushSubscription extends Model
{
    protected $fillable = [
        'player_id',
        'user_id',
        'account_declined_by',
        'endpoint',
        'endpoint_hash',
        'public_key',
        'auth_token',
        'content_encoding',
        'user_agent',
        'last_delivered_at',
    ];

    protected $hidden = [
        'endpoint',
        'endpoint_hash',
        'public_key',
        'auth_token',
    ];

    protected function casts(): array
    {
        return [
            'player_id' => 'integer',
            'user_id' => 'integer',
            'last_delivered_at' => 'datetime',
        ];
    }

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Quita uno de los dos usos del móvil. Si ya no le queda ninguno, se
     * borra la fila. Devuelve si el móvil sigue recibiendo otros avisos.
     */
    public function detach(string $role): bool
    {
        $this->forceFill([$role => null]);

        if ($this->player_id === null && $this->user_id === null) {
            $this->delete();

            return false;
        }

        $this->save();

        return true;
    }
}
