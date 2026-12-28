<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AppStatusAlert;
use App\Services\AppStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Comprueba el estado de la app y avisa al administrador por correo cuando
 * algo deja de funcionar y cuando se soluciona. Un problema tiene que verse
 * en dos comprobaciones seguidas antes de avisar, para no alarmar por un
 * reinicio de unos segundos.
 *
 * Las tareas programadas no se vigilan aquí: si se paran, esta comprobación
 * tampoco se ejecuta. El correo tampoco: si falla, el aviso no saldría.
 */
class WatchAppStatus extends Command
{
    public const STATE_KEY = 'app-status:alert-state';

    // Comprobaciones que, en estado de fallo, merecen un correo.
    private const WATCHED = ['queue', 'debug'];

    protected $signature = 'app:watch-status';

    protected $description = 'Avisa al administrador por correo si algo deja de funcionar';

    public function handle(AppStatus $status): int
    {
        $adminId = config('auth.catalog_admin_user_id');
        $admin = is_numeric($adminId) ? User::query()->find((int) $adminId) : null;

        if ($admin === null) {
            return self::SUCCESS;
        }

        $report = $status->report();
        $checks = [];
        $failing = [];

        foreach ($report['checks'] as $check) {
            $checks[$check['key']] = $check;

            if (in_array($check['key'], self::WATCHED, true) && $check['state'] === 'error') {
                $failing[] = $check['key'];
            }
        }

        $state = $status->alertState(self::STATE_KEY);
        $failedTotal = $report['failed']['total'];

        // La primera vez solo se toma nota: los fallos antiguos no son nuevos.
        if ($state === null) {
            $status->saveAlertState(self::STATE_KEY, ['seen' => $failing, 'alerted' => [], 'failed_total' => $failedTotal]);

            return self::SUCCESS;
        }

        // Envíos fallidos nuevos desde el último aviso: también se avisa.
        if ($failedTotal > $state['failed_total']) {
            $failing[] = 'failed';
        }

        $confirmed = array_values(array_intersect($failing, $state['seen']));
        $newProblems = array_values(array_diff($confirmed, $state['alerted']));

        // Solo se recupera lo que vuelve a estar bien: una advertencia («no se
        // puede comprobar») no es haberse solucionado, y sigue pendiente.
        // «failed» no se recupera: cada envío fallido nuevo es un aviso nuevo.
        $recovered = [];
        foreach ($state['alerted'] as $key) {
            if ($key !== 'failed' && ($checks[$key]['state'] ?? null) === 'ok') {
                $recovered[] = $key;
            }
        }

        $alerted = [];
        foreach ([...$state['alerted'], ...$newProblems] as $key) {
            if ($key !== 'failed' && ! in_array($key, $recovered, true) && ! in_array($key, $alerted, true)) {
                $alerted[] = $key;
            }
        }

        // Lo que queda pendiente, para no decir que todo va bien: lo avisado
        // que sigue fallando, lo avisado que ahora no se puede comprobar (ni
        // bien ni mal) y los fallos vistos por primera vez, que se avisarán
        // si se confirman en la siguiente comprobación.
        $title = fn (string $key) => $key === 'failed' ? 'Envíos fallidos' : ($checks[$key]['title'] ?? $key);
        $stillFailing = [];
        $unknown = [];
        foreach ($alerted as $key) {
            if (in_array($key, $newProblems, true)) {
                continue;
            }

            if (($checks[$key]['state'] ?? null) === 'error') {
                $stillFailing[] = $title($key);
            } else {
                $unknown[] = $title($key);
            }
        }

        $unconfirmed = [];
        foreach ($failing as $key) {
            if (! in_array($key, $newProblems, true) && ! in_array($key, $alerted, true)) {
                $unconfirmed[] = $title($key);
            }
        }

        $next = [
            'seen' => $failing,
            'alerted' => $alerted,
            'failed_total' => in_array('failed', $newProblems, true) || $failedTotal < $state['failed_total']
                ? $failedTotal
                : $state['failed_total'],
        ];

        if ($newProblems !== [] || $recovered !== []) {
            $problems = array_map(fn (string $key) => $key === 'failed'
                ? ['title' => 'Envíos fallidos', 'summary' => $this->failedSummary($failedTotal - $state['failed_total'])]
                : ['title' => $checks[$key]['title'], 'summary' => $checks[$key]['summary']], $newProblems);

            try {
                $admin->notifyNow(new AppStatusAlert(
                    $problems,
                    array_map($title, $recovered),
                    $stillFailing,
                    $unconfirmed,
                    $unknown,
                ));
            } catch (Throwable $exception) {
                // Sin enviar no se marca como avisado: se reintenta en la siguiente comprobación.
                Log::warning('No se pudo enviar el aviso de estado de la app', ['error' => $exception->getMessage()]);
                $status->saveAlertState(self::STATE_KEY, ['seen' => $failing, 'alerted' => $state['alerted'], 'failed_total' => $state['failed_total']]);

                return self::SUCCESS;
            }
        }

        $status->saveAlertState(self::STATE_KEY, $next);

        return self::SUCCESS;
    }

    private function failedSummary(int $new): string
    {
        return $new === 1 ? '1 envío nuevo ha fallado.' : "{$new} envíos nuevos han fallado.";
    }
}
