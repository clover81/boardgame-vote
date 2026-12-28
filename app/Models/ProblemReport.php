<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso de un problema enviado por un usuario desde la app.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $message
 * @property string|null $page
 * @property string|null $user_agent
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface $created_at
 */
class ProblemReport extends Model
{
    protected $fillable = ['user_id', 'message', 'page', 'user_agent'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Página de la app desde la que se avisa: solo rutas propias
     * (empiezan por una barra y no por dos), nunca otra web.
     */
    public static function cleanPage(mixed $page): ?string
    {
        if (! is_string($page) || $page === '' || strlen($page) > 2048) {
            return null;
        }

        return str_starts_with($page, '/') && ! str_starts_with($page, '//') && ! str_contains($page, '\\')
            ? $page
            : null;
    }
}
