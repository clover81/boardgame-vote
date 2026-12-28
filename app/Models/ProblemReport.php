<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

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
     * Parámetros de ruta que son identificadores numéricos conocidos (una
     * sesión, una partida…). Cualquier otro, aunque sea un número, puede ser
     * una credencial y se cambia por su nombre.
     */
    private const ID_PARAMETERS = ['bggId', 'collection', 'game', 'invitation', 'meetup', 'play', 'player', 'poll'];

    /**
     * Página de la app desde la que se avisa: solo rutas propias (empiezan
     * por una barra y no por dos), nunca otra web, y sin nada privado. Se
     * quitan la consulta y el ancla, y los parámetros de la ruta que no son
     * identificadores conocidos (tokens de invitado, del calendario, de
     * contraseña…) se cambian por su nombre: «/invitation/{token}». Limpiar
     * una página ya limpia la deja igual.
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

    /** La ruta con solo los identificadores conocidos y los nombres fijos. */
    private static function withoutSecrets(string $path): string
    {
        $request = Request::create($path, 'GET');
        $routes = array_filter(app('router')->getRoutes()->get('GET'), fn (Route $route) => ! $route->isFallback);

        foreach ($routes as $route) {
            if (! $route->matches($request)) {
                continue;
            }

            // Una copia: la ruta de verdad no debe quedarse con estos valores.
            $values = (clone $route)->bind($request)->parameters();

            return '/'.ltrim((string) preg_replace_callback(
                '/\{(\w+)\??\}/',
                fn (array $match) => in_array($match[1], self::ID_PARAMETERS, true)
                    && is_string($value = $values[$match[1]] ?? null) && preg_match('/^\d{1,10}$/', $value) === 1
                    ? $value
                    : '{'.$match[1].'}',
                $route->uri(),
            ), '/');
        }

        // Ya limpia («/invitation/{token}», «/calendario/{token}.ics»): igual.
        foreach ($routes as $route) {
            if (self::isCleanedForm($path, $route->uri())) {
                return $path;
            }
        }

        // Página que la app no conoce: solo los nombres fijos de sus rutas.
        $known = [];
        foreach ($routes as $route) {
            foreach (explode('/', $route->uri()) as $segment) {
                if (! str_contains($segment, '{')) {
                    $known[$segment] = true;
                }
            }
        }

        return implode('/', array_map(
            fn (string $segment) => $segment === '' || isset($known[$segment]) ? $segment : '…',
            explode('/', $path),
        ));
    }

    /** Si la ruta es la forma limpia de esta plantilla de ruta. */
    private static function isCleanedForm(string $path, string $uri): bool
    {
        $pathSegments = explode('/', trim($path, '/'));
        $uriSegments = explode('/', trim($uri, '/'));

        if (count($pathSegments) !== count($uriSegments)) {
            return false;
        }

        foreach ($uriSegments as $i => $segment) {
            // Trozos fijos y parámetros por separado: «{token}.ics».
            $parts = preg_split('/\{(\w+)\??\}/', $segment, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$segment];
            $pattern = '';
            foreach ($parts as $index => $part) {
                $pattern .= $index % 2 === 0
                    ? preg_quote($part, '/')
                    : (in_array($part, self::ID_PARAMETERS, true) ? '(?:\{'.$part.'\}|\d{1,10})' : '\{'.$part.'\}');
            }

            if (preg_match('/^'.$pattern.'$/', $pathSegments[$i]) !== 1) {
                return false;
            }
        }

        return true;
    }
}
