<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
     *
     * Se aplica en la base, no sobre esta instancia: solo se quita el uso si
     * sigue siendo el que se leyó (otra petición puede haber ligado el móvil
     * a otra cuenta o a otro invitado entretanto) y solo se borra la fila si
     * de verdad se ha quedado sin nadie. Después la instancia refleja la base.
     *
     * $also se guarda a la vez, con la misma condición (p. ej. recordar que
     * la cuenta los desactivó).
     *
     * @param  'player_id'|'user_id'  $role
     * @param  array<string, mixed>  $also
     */
    public function detach(string $role, array $also = []): bool
    {
        $owner = $this->getOriginal($role);
        $id = $this->getKey();

        $fresh = DB::transaction(function () use ($role, $owner, $id, $also): ?self {
            if ($owner !== null) {
                static::query()->whereKey($id)->where($role, $owner)->update([$role => null, ...$also]);
            }
            static::query()->whereKey($id)->whereNull('player_id')->whereNull('user_id')->delete();

            return static::query()->whereKey($id)->first();
        });

        if ($fresh === null) {
            $this->exists = false;

            return false;
        }

        $this->setRawAttributes($fresh->getAttributes(), true);

        return true;
    }
}
