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
