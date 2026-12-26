<?php

use App\Http\Middleware\HandleInertiaRequests;

// Cliente de las pruebas de concurrencia: sesiones independientes y
// ráfagas de peticiones simultáneas contra un servidor con varios procesos.
require __DIR__.'/bootstrap.php';

define('BASE', (string) getenv('CONCURRENCY_URL'));

final class Client
{
    public string $jar;

    public function __construct(public string $label = 'anon')
    {
        $this->jar = tempnam(concurrencyTmp(), 'jar');
    }

    public function xsrf(): string
    {
        foreach (file($this->jar) ?: [] as $line) {
            $parts = explode("\t", trim($line));
            if (count($parts) === 7 && $parts[5] === 'XSRF-TOKEN') {
                return urldecode($parts[6]);
            }
        }

        return '';
    }

    public function handle(string $method, string $path, array $data = [], array $headers = [])
    {
        $ch = curl_init(BASE.$path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => self::headers([
                'Accept: text/html,application/json',
                'X-XSRF-TOKEN: '.$this->xsrf(),
                'X-Requested-With: XMLHttpRequest',
            ], $headers),
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }

        return $ch;
    }

    /** Cabeceras por defecto, salvo las que la petición da con otro valor. */
    private static function headers(array $defaults, array $extra): array
    {
        $name = fn (string $line) => strtolower(trim(strstr($line, ':', true)));
        $given = array_map($name, $extra);

        return [...array_filter($defaults, fn ($line) => ! in_array($name($line), $given, true)), ...$extra];
    }

    public function send(string $method, string $path, array $data = [], array $headers = []): array
    {
        return run([$this->handle($method, $path, $data, $headers)])[0];
    }

    public function copy(): self
    {
        $c = new self($this->label);
        copy($this->jar, $c->jar);

        return $c;
    }

    private static array $cache = [];

    public static function login(string $email): self
    {
        if (isset(self::$cache[$email])) {
            return self::$cache[$email]->copy();
        }
        $client = new self($email);
        $client->send('GET', '/login');
        $r = $client->send('POST', '/login', ['email' => $email, 'password' => 'password']);
        if (! in_array($r['status'], [302, 303, 409], true)) {
            throw new RuntimeException("login $email: {$r['status']}");
        }
        self::$cache[$email] = $client;

        return $client->copy();
    }
}

/** Lanza todas a la vez y devuelve estado, cabeceras y cuerpo de cada una. */
function run(array $handles): array
{
    $multi = curl_multi_init();
    foreach ($handles as $h) {
        curl_multi_add_handle($multi, $h);
    }
    do {
        $status = curl_multi_exec($multi, $active);
        if ($active) {
            curl_multi_select($multi);
        }
    } while ($active && $status === CURLM_OK);
    $out = [];
    foreach ($handles as $h) {
        $raw = curl_multi_getcontent($h);
        $size = curl_getinfo($h, CURLINFO_HEADER_SIZE);
        $out[] = [
            'status' => curl_getinfo($h, CURLINFO_RESPONSE_CODE),
            'time' => curl_getinfo($h, CURLINFO_TOTAL_TIME),
            'headers' => substr((string) $raw, 0, $size),
            'body' => substr((string) $raw, $size),
        ];
        curl_multi_remove_handle($multi, $h);
    }

    return $out;
}

function statuses(array $results): string
{
    $count = array_count_values(array_map(fn ($r) => (string) $r['status'], $results));
    ksort($count);

    return json_encode($count);
}

/**
 * Resultado de una comprobación. $known marca un fallo ya conocido y
 * pendiente (p. ej. «A4»): se muestra, pero no hace fallar la ejecución; si
 * deja de fallar, también se avisa, para quitar la marca.
 */
function report(string $name, bool $ok, string $detail, ?string $known = null): void
{
    static $registered = false;
    if (! $registered) {
        $registered = true;
        register_shutdown_function(function () {
            if ($GLOBALS['concurrencyFailures'] ?? 0) {
                exit(1);
            }
        });
    }

    $label = match (true) {
        $ok && $known !== null => "OK (ya no falla: quitar la marca $known)",
        $ok => 'OK',
        $known !== null => "CONOCIDO $known",
        default => 'FALLO',
    };
    if (! $ok && $known === null) {
        $GLOBALS['concurrencyFailures'] = ($GLOBALS['concurrencyFailures'] ?? 0) + 1;
    }
    printf("%s · %s — %s\n", $label, $name, $detail);
}

function seedData(): array
{
    return json_decode(file_get_contents(concurrencyTmp().'/seed.json'), true);
}

/** Sigue la redirección como Inertia y devuelve errores y avisos de la sesión. */
function outcome(Client $client, array $result, array $inertia): string
{
    if (! preg_match('/^location:\s*(\S+)/mi', $result['headers'], $m)) {
        return 'HTTP '.$result['status'].' '.substr(strip_tags($result['body']), 0, 120);
    }
    $path = preg_replace('#^https?://[^/]+#', '', $m[1]);
    $page = json_decode($client->send('GET', $path, [], $inertia)['body'], true);
    $props = $page['props'] ?? [];

    return json_encode(array_filter([
        'errors' => $props['errors'] ?? null,
        'flash' => array_filter((array) ($props['flash'] ?? [])),
    ]), JSON_UNESCAPED_UNICODE);
}

function inertiaHeaders(): array
{
    return ['X-Inertia: true', 'X-Inertia-Version: '.(app(HandleInertiaRequests::class)->version(request()) ?? '')];
}
