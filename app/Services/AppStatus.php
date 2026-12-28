<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Estado de la app para el administrador: si funcionan las tareas
 * programadas y la cola (de las que dependen los correos, los avisos al
 * móvil, los recordatorios y el cierre de votaciones), qué envíos han
 * fallado y si el correo y los avisos al móvil están configurados.
 */
class AppStatus
{
    public const SCHEDULER_KEY = 'app-status:scheduler-beat';

    public const QUEUE_KEY = 'app-status:queue-beat';

    // Margen antes de dar algo por parado: el latido llega cada minuto.
    private const SCHEDULER_STALE_MINUTES = 3;

    private const QUEUE_STALE_MINUTES = 5;

    // Un trabajo de la cola principal esperando más que esto indica que nadie la atiende.
    private const PENDING_STALE_MINUTES = 10;

    public function recordSchedulerBeat(): void
    {
        $this->store()->forever(self::SCHEDULER_KEY, now()->getTimestamp());
    }

    public function recordQueueBeat(): void
    {
        $this->store()->forever(self::QUEUE_KEY, now()->getTimestamp());
    }

    /**
     * Lo último que se avisó al administrador por correo (ver WatchAppStatus).
     *
     * Nulo si nunca se ha comprobado.
     *
     * @return array{seen: list<string>, alerted: list<string>, failed_total: int}|null
     */
    public function alertState(string $key): ?array
    {
        $value = rescue(fn () => $this->store()->get($key), null, false);

        if (! is_array($value)) {
            return null;
        }

        $list = fn (mixed $items): array => is_array($items) ? array_values(array_filter($items, 'is_string')) : [];

        return [
            'seen' => $list($value['seen'] ?? null),
            'alerted' => $list($value['alerted'] ?? null),
            'failed_total' => is_int($value['failed_total'] ?? null) ? $value['failed_total'] : 0,
        ];
    }

    /** @param array{seen: list<string>, alerted: list<string>, failed_total: int} $state */
    public function saveAlertState(string $key, array $state): void
    {
        $this->store()->forever($key, $state);
    }

    /**
     * @return array{checked_at: string, overall: string, checks: list<array{key: string, title: string, state: string, summary: string, detail: string|null}>, failed: array{total: int, recent: list<array{id: int|string, job: string, queue: string, error: string, failed_at: string}>}}
     */
    public function report(): array
    {
        $failed = $this->failedJobs();

        $checks = [
            $this->schedulerCheck(),
            $this->queueCheck(),
            $this->failedCheck($failed['total'], $failed['last_week']),
            $this->mailCheck(),
            $this->pushCheck(),
            $this->debugCheck(),
        ];

        $states = array_column($checks, 'state');

        return [
            'checked_at' => now()->toIso8601String(),
            'overall' => in_array('error', $states, true) ? 'error' : (in_array('warning', $states, true) ? 'warning' : 'ok'),
            'checks' => $checks,
            'failed' => ['total' => $failed['total'], 'recent' => $failed['recent']],
        ];
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function schedulerCheck(): array
    {
        $beat = $this->beat(self::SCHEDULER_KEY);
        $title = 'Tareas programadas';
        $detail = 'Cierran las votaciones al vencer el plazo y mandan los recordatorios.';

        if ($beat === null) {
            return $this->check('scheduler', $title, 'error', 'Sin señal todavía. Comprueba que el programador de tareas está activado en Laravel Cloud.', $detail);
        }

        if ($beat->diffInMinutes(now()) > self::SCHEDULER_STALE_MINUTES) {
            return $this->check('scheduler', $title, 'error', 'Paradas desde '.$this->ago($beat).'.', $detail);
        }

        return $this->check('scheduler', $title, 'ok', 'Funcionan. Última señal '.$this->ago($beat).'.', $detail);
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function queueCheck(): array
    {
        $title = 'Envíos en segundo plano';
        $detail = 'Mandan los correos y los avisos al móvil.';

        if (config('queue.default') === 'sync') {
            return $this->check('queue', $title, 'ok', 'Se envían al momento, sin cola.', $detail);
        }

        $oldestPending = $this->oldestPendingJob();

        if ($oldestPending !== null && $oldestPending->diffInMinutes(now()) > self::PENDING_STALE_MINUTES) {
            return $this->check('queue', $title, 'error', 'Hay envíos esperando desde '.$this->ago($oldestPending).'. Comprueba que hay un proceso de cola activo en Laravel Cloud.', $detail);
        }

        $beat = $this->beat(self::QUEUE_KEY);

        if ($beat === null) {
            return $this->check('queue', $title, 'warning', 'Sin señal todavía. Llega en cuanto funcionen las tareas programadas y la cola.', $detail);
        }

        if ($beat->diffInMinutes(now()) > self::QUEUE_STALE_MINUTES) {
            $scheduler = $this->beat(self::SCHEDULER_KEY);
            $schedulerDown = $scheduler === null || $scheduler->diffInMinutes(now()) > self::SCHEDULER_STALE_MINUTES;

            // Sin tareas programadas no se encola el latido: la cola puede estar bien.
            return $schedulerDown
                ? $this->check('queue', $title, 'warning', 'No se puede comprobar mientras las tareas programadas estén paradas. Última señal '.$this->ago($beat).'.', $detail)
                : $this->check('queue', $title, 'error', 'Parados desde '.$this->ago($beat).'.', $detail);
        }

        return $this->check('queue', $title, 'ok', 'Funcionan. Última señal '.$this->ago($beat).'.', $detail);
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function failedCheck(int $total, int $lastWeek): array
    {
        $title = 'Envíos fallidos';

        if ($total === 0) {
            return $this->check('failed', $title, 'ok', 'Ninguno.', null);
        }

        $summary = $total === 1 ? '1 envío ha fallado' : "{$total} envíos han fallado";
        $summary .= $lastWeek === 0 ? ', ninguno en la última semana.' : ($lastWeek === $total ? ', todos en la última semana.' : ", {$lastWeek} en la última semana.");

        return $this->check('failed', $title, $lastWeek > 0 ? 'warning' : 'ok', $summary, 'Abajo tienes los últimos, con el motivo.');
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function mailCheck(): array
    {
        $mailer = config('mail.default');
        $title = 'Correo';

        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->check('mail', $title, 'error', 'No se envían correos: se guardan en el registro. Configura un servicio de correo (MAIL_MAILER).', null);
        }

        $from = config('mail.from.address');

        if (! is_string($from) || $from === '' || str_ends_with($from, '@example.com')) {
            return $this->check('mail', $title, 'warning', 'Falta el remitente (MAIL_FROM_ADDRESS): muchos correos acabarán en spam o no saldrán.', null);
        }

        return $this->check('mail', $title, 'ok', 'Configurado ('.(is_string($mailer) ? $mailer : 'correo').').', null);
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function pushCheck(): array
    {
        $configured = filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));

        return $configured
            ? $this->check('push', 'Avisos al móvil', 'ok', 'Configurados.', null)
            : $this->check('push', 'Avisos al móvil', 'warning', 'Sin claves VAPID: todos los avisos se mandarán por correo.', null);
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function debugCheck(): array
    {
        if (app()->isProduction() && config('app.debug') === true) {
            return $this->check('debug', 'Modo de depuración', 'error', 'Activado en producción: un error mostraría detalles internos a cualquiera. Pon APP_DEBUG=false.', null);
        }

        return $this->check('debug', 'Modo de depuración', 'ok', app()->isProduction() ? 'Desactivado.' : 'Entorno de pruebas.', null);
    }

    /**
     * @return array{total: int, last_week: int, recent: list<array{id: int|string, job: string, queue: string, error: string, failed_at: string}>}
     */
    private function failedJobs(): array
    {
        $table = config('queue.failed.table');

        if (! is_string($table) || ! $this->hasTable($table)) {
            return ['total' => 0, 'last_week' => 0, 'recent' => []];
        }

        $query = fn () => DB::connection(config('queue.failed.database'))->table($table);

        $recent = $query()
            ->orderByDesc('failed_at')
            ->limit(10)
            ->get(['id', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(function (object $row): array {
                $payload = json_decode((string) $row->payload, true);
                $job = is_array($payload) && is_string($payload['displayName'] ?? null) ? $payload['displayName'] : 'Trabajo desconocido';

                return [
                    'id' => is_int($row->id) ? $row->id : (string) $row->id,
                    'job' => class_basename($job),
                    'queue' => (string) $row->queue,
                    // Solo la primera línea: el motivo, sin la traza completa.
                    'error' => Str::limit(trim(strtok((string) $row->exception, "\n") ?: ''), 300),
                    'failed_at' => CarbonImmutable::parse((string) $row->failed_at)->toIso8601String(),
                ];
            })
            ->all();

        return [
            'total' => $query()->count(),
            'last_week' => $query()->where('failed_at', '>=', now()->subWeek())->count(),
            'recent' => array_values($recent),
        ];
    }

    public function flushFailedJobs(): void
    {
        $table = config('queue.failed.table');

        if (is_string($table) && $this->hasTable($table)) {
            DB::connection(config('queue.failed.database'))->table($table)->delete();
        }
    }

    private function oldestPendingJob(): ?CarbonImmutable
    {
        if (config('queue.default') !== 'database') {
            return null;
        }

        $connection = config('queue.connections.database');
        $table = is_array($connection) && is_string($connection['table'] ?? null) ? $connection['table'] : 'jobs';
        $queue = is_array($connection) && is_string($connection['queue'] ?? null) ? $connection['queue'] : 'default';

        if (! $this->hasTable($table)) {
            return null;
        }

        // Solo la cola principal: la de descripciones puede esperar a propósito.
        $oldest = DB::table($table)
            ->where('queue', $queue)
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->getTimestamp())
            ->min('available_at');

        return is_numeric($oldest) ? CarbonImmutable::createFromTimestamp((int) $oldest) : null;
    }

    private function beat(string $key): ?CarbonImmutable
    {
        $value = rescue(fn () => $this->store()->get($key), null, false);

        return is_int($value) ? CarbonImmutable::createFromTimestamp($value) : null;
    }

    /**
     * La web, las tareas programadas y la cola pueden ir en máquinas
     * distintas: los latidos van a la base de datos, que todas comparten,
     * aunque la caché normal sea local.
     */
    private function store(): Repository
    {
        return is_array(config('cache.stores.database')) ? Cache::store('database') : Cache::store();
    }

    private function hasTable(string $table): bool
    {
        return rescue(fn () => Schema::hasTable($table), false, false) === true;
    }

    private function ago(CarbonImmutable $time): string
    {
        return $time->settings(['locale' => 'es'])->diffForHumans();
    }

    /**
     * @return array{key: string, title: string, state: string, summary: string, detail: string|null}
     */
    private function check(string $key, string $title, string $state, string $summary, ?string $detail): array
    {
        return compact('key', 'title', 'state', 'summary', 'detail');
    }
}
