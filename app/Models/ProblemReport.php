<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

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
     * Página de la app desde la que se avisa: solo rutas propias (empiezan
     * por una barra y no por dos), nunca otra web, y sin nada privado. Se
     * quitan la consulta y el ancla, y los trozos de la ruta que no son un
     * número (tokens de invitado, del calendario, de contraseña…) se cambian
     * por su nombre: «/invitation/{token}».
     */
    public static function cleanPage(mixed $page): ?string
    {
        if (! is_string($page) || $page === '' || strlen($page) > 2048) {
            return null;
        }

        // Espacios y caracteres de control: el navegador quita tabuladores y
        // saltos de línea, y «/\t/otra.web» acabaría siendo «//otra.web».
        if (preg_match('/[\x00-\x20\x7F\\\\]/', $page) === 1
            || ! str_starts_with($page, '/') || str_starts_with($page, '//')) {
            return null;
        }

        // Ya empieza por «/»: sin la consulta ni el ancla sigue empezando así.
        return self::withoutSecrets(explode('?', explode('#', $page, 2)[0], 2)[0]);
    }

    /** La ruta con solo los números (identificadores) y los nombres fijos. */
    private static function withoutSecrets(string $path): string
    {
        $request = Request::create($path, 'GET');

        foreach (app('router')->getRoutes()->get('GET') as $route) {
            if ($route->isFallback || ! $route->matches($request)) {
                continue;
            }

            // Una copia: la ruta de verdad no debe quedarse con estos valores.
            $values = (clone $route)->bind($request)->parameters();

            return '/'.ltrim((string) preg_replace_callback(
                '/\{(\w+)\??\}/',
                fn (array $match) => is_string($value = $values[$match[1]] ?? null) && preg_match('/^\d{1,10}$/', $value) === 1
                    ? $value
                    : '{'.$match[1].'}',
                $route->uri(),
            ), '/');
        }

        // Página que la app no conoce: se quedan las palabras y los números.
        return implode('/', array_map(
            fn (string $segment) => $segment === '' || preg_match('/^([a-z][a-z-]{0,30}|\d{1,10})$/', $segment) === 1 ? $segment : '…',
            explode('/', $path),
        ));
    }
}
