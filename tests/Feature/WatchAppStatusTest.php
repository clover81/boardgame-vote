<?php

use App\Console\Commands\WatchAppStatus;
use App\Models\User;
use App\Notifications\AppStatusAlert;
use App\Services\AppStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create();
    config([
        'auth.catalog_admin_user_id' => $this->admin->id,
        'queue.default' => 'database',
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@clover.test',
    ]);
    $this->travelTo(now()->startOfMinute());
    $this->status = app(AppStatus::class);
    $this->healthy = function () {
        $this->status->recordSchedulerBeat();
        $this->status->recordQueueBeat();
    };
    $this->watch = fn () => $this->artisan('app:watch-status')->assertSuccessful();
});

function failJob(): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\SendAccountPush']),
        'exception' => 'RuntimeException: push rechazado',
        'failed_at' => now(),
    ]);
}

function sentAlerts(User $admin): array
{
    return Notification::sent($admin, AppStatusAlert::class)->all();
}

test('se comprueba cada cinco minutos', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'app:watch-status'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});

test('con todo bien, no se avisa', function () {
    foreach (range(1, 3) as $i) {
        ($this->healthy)();
        ($this->watch)();
        $this->travel(5)->minutes();
    }

    Notification::assertNothingSent();
});

test('la cola parada se avisa una vez, tras dos comprobaciones, y otra al volver', function () {
    ($this->healthy)();
    ($this->watch)();

    // La cola deja de dar señal; las tareas programadas siguen.
    $this->travel(10)->minutes();
    $this->status->recordSchedulerBeat();
    ($this->watch)();
    Notification::assertNothingSent();

    $this->travel(5)->minutes();
    $this->status->recordSchedulerBeat();
    ($this->watch)();

    $this->travel(5)->minutes();
    $this->status->recordSchedulerBeat();
    ($this->watch)();

    expect(sentAlerts($this->admin))->toHaveCount(1);
    Notification::assertSentTo($this->admin, AppStatusAlert::class, function (AppStatusAlert $alert) {
        $mail = $alert->toMail($this->admin);

        return $alert->problems[0]['title'] === 'Envíos en segundo plano'
            && $mail->subject === 'Clover: algo no funciona'
            && str_contains($mail->render(), 'Parados desde');
    });

    // Vuelve a funcionar: un aviso más, y nada después.
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(2)
        ->and($alerts[1]->problems)->toBe([])
        ->and($alerts[1]->recovered)->toBe(['Envíos en segundo plano'])
        ->and($alerts[1]->toMail($this->admin)->subject)->toBe('Clover: todo vuelve a funcionar');
});

test('un reinicio breve no avisa', function () {
    ($this->healthy)();
    ($this->watch)();

    $this->travel(10)->minutes();
    $this->status->recordSchedulerBeat();
    ($this->watch)();

    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    Notification::assertNothingSent();
});

test('los envíos fallidos nuevos se avisan; los antiguos de antes de vigilar, no', function () {
    failJob();
    ($this->healthy)();
    ($this->watch)();
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();
    Notification::assertNothingSent();

    failJob();
    failJob();
    foreach (range(1, 3) as $i) {
        $this->travel(5)->minutes();
        ($this->healthy)();
        ($this->watch)();
    }

    expect(sentAlerts($this->admin))->toHaveCount(1)
        ->and(sentAlerts($this->admin)[0]->problems)->toBe([['title' => 'Envíos fallidos', 'summary' => '2 envíos nuevos han fallado.']]);

    // Tras vaciar la lista, un fallo nuevo vuelve a avisar.
    $this->status->flushFailedJobs();
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();
    failJob();
    foreach (range(1, 2) as $i) {
        $this->travel(5)->minutes();
        ($this->healthy)();
        ($this->watch)();
    }

    expect(sentAlerts($this->admin))->toHaveCount(2)
        ->and(sentAlerts($this->admin)[1]->problems[0]['summary'])->toBe('1 envío nuevo ha fallado.');
});

test('el correo sale aunque la cola no funcione, y si falla se reintenta', function () {
    expect(new AppStatusAlert([], []))->not->toBeInstanceOf(ShouldQueue::class);

    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    ($this->healthy)();
    ($this->watch)();

    // El envío falla: no se marca como avisado.
    Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('smtp caído'));
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    expect($this->status->alertState(WatchAppStatus::STATE_KEY)['alerted'])->toBe([]);
});

test('sin administrador configurado no hace nada', function () {
    config(['auth.catalog_admin_user_id' => null]);
    ($this->watch)();

    expect($this->status->alertState(WatchAppStatus::STATE_KEY))->toBeNull();
});

test('pasar de fallo a «no se puede comprobar» no cuenta como recuperado', function () {
    ($this->healthy)();
    ($this->watch)();

    // La cola se para con las tareas programadas en marcha: se avisa.
    foreach (range(1, 2) as $i) {
        $this->travel(10)->minutes();
        $this->status->recordSchedulerBeat();
        ($this->watch)();
    }
    expect(sentAlerts($this->admin))->toHaveCount(1);

    // Se paran también las tareas programadas: la cola queda en advertencia
    // («no se puede comprobar»), que no es haberse solucionado.
    foreach (range(1, 3) as $i) {
        $this->travel(5)->minutes();
        ($this->watch)();
    }
    expect($this->status->report()['checks'][1]['state'])->toBe('warning')
        ->and(sentAlerts($this->admin))->toHaveCount(1);

    // Cuando vuelve de verdad, entonces sí.
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(2)
        ->and($alerts[1]->recovered)->toBe(['Envíos en segundo plano']);
});

test('si algo vuelve a funcionar pero queda otro problema, el correo no dice que todo funciona', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    ($this->healthy)();
    ($this->watch)();

    // Depuración activada y, después, la cola parada: los dos avisados.
    foreach (range(1, 2) as $i) {
        $this->travel(10)->minutes();
        $this->status->recordSchedulerBeat();
        ($this->watch)();
    }
    expect(collect(sentAlerts($this->admin))->flatMap->problems->pluck('title')->all())
        ->toBe(['Modo de depuración', 'Envíos en segundo plano']);

    // Vuelve la cola; la depuración sigue activada.
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(3)
        ->and($alerts[2]->recovered)->toBe(['Envíos en segundo plano']);

    $mail = $alerts[2]->toMail($this->admin);
    $html = (string) $mail->render();
    expect($mail->subject)->toBe('Clover: algo vuelve a funcionar')
        ->and($mail->subject)->not->toBe('Clover: todo vuelve a funcionar')
        ->and($html)->not->toContain('Todo vuelve a funcionar')
        ->and($html)->toContain('Sigue sin funcionar: Modo de depuración');
});

test('si la cola vuelve justo cuando aparece otro fallo, no dice que todo funciona ni avisa antes de tiempo', function () {
    ($this->healthy)();
    ($this->watch)();

    // La cola se para y se avisa.
    foreach (range(1, 2) as $i) {
        $this->travel(10)->minutes();
        $this->status->recordSchedulerBeat();
        ($this->watch)();
    }
    expect(sentAlerts($this->admin))->toHaveCount(1);

    // Vuelve la cola y, a la vez, se activa la depuración por primera vez.
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(2)
        ->and($alerts[1]->problems)->toBe([])
        ->and($alerts[1]->recovered)->toBe(['Envíos en segundo plano'])
        ->and($alerts[1]->unconfirmed)->toBe(['Modo de depuración']);
    $mail = $alerts[1]->toMail($this->admin);
    expect($mail->subject)->toBe('Clover: algo vuelve a funcionar')
        ->and((string) $mail->render())->not->toContain('Todo vuelve a funcionar')
        ->and((string) $mail->render())->toContain('Modo de depuración');

    // La depuración se avisa como fallo nuevo solo tras la segunda comprobación.
    $this->travel(5)->minutes();
    ($this->healthy)();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(3)
        ->and($alerts[2]->problems[0]['title'])->toBe('Modo de depuración');
});

test('un problema avisado que ahora no se puede comprobar no se da por bueno ni por roto', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    ($this->healthy)();
    ($this->watch)();

    // Depuración y cola avisadas.
    foreach (range(1, 2) as $i) {
        $this->travel(10)->minutes();
        $this->status->recordSchedulerBeat();
        ($this->watch)();
    }
    expect(sentAlerts($this->admin))->toHaveCount(2);

    // Se arregla la depuración, pero se paran las tareas programadas: la
    // cola queda sin poder comprobarse.
    config(['app.debug' => false]);
    $this->travel(5)->minutes();
    ($this->watch)();

    $alerts = sentAlerts($this->admin);
    expect($alerts)->toHaveCount(3)
        ->and($alerts[2]->recovered)->toBe(['Modo de depuración'])
        ->and($alerts[2]->stillFailing)->toBe([])
        ->and($alerts[2]->unknown)->toBe(['Envíos en segundo plano']);
    $html = (string) $alerts[2]->toMail($this->admin)->render();
    expect($alerts[2]->toMail($this->admin)->subject)->toBe('Clover: algo vuelve a funcionar')
        ->and($html)->toContain('No se puede comprobar ahora: Envíos en segundo plano')
        ->and($html)->not->toContain('Sigue sin funcionar');
});
