<?php

use App\Jobs\QueueHeartbeat;
use App\Models\User;
use App\Services\AppStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create();
    config([
        'auth.catalog_admin_user_id' => $this->admin->id,
        'queue.default' => 'database',
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@clover.test',
        'services.webpush.public_key' => 'publica',
        'services.webpush.private_key' => 'privada',
    ]);
    $this->travelTo(now()->startOfMinute());
});

function appStatusCheck(string $key): array
{
    return collect(app(AppStatus::class)->report()['checks'])->firstWhere('key', $key);
}

function pendingJob(string $queue, int $minutesAgo): void
{
    DB::table('jobs')->insert([
        'queue' => $queue,
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subMinutes($minutesAgo)->getTimestamp(),
        'created_at' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ]);
}

test('solo el administrador abre el estado de la app', function () {
    $this->actingAs(User::factory()->create())->get('/settings/estado')->assertForbidden();
    $this->actingAs(User::factory()->create())->delete('/settings/estado/fallos')->assertForbidden();

    $this->actingAs($this->admin)
        ->get('/settings/estado')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Status')
            ->has('status.checks', 6)
            ->where('status.overall', 'error'));
});

test('los latidos se guardan en la base de datos aunque la caché sea local', function () {
    config(['cache.default' => 'array']);
    app(AppStatus::class)->recordSchedulerBeat();

    expect(DB::table('cache')->where('key', 'like', '%'.AppStatus::SCHEDULER_KEY)->exists())->toBeTrue()
        ->and(appStatusCheck('scheduler')['state'])->toBe('ok');
});

test('sin latidos, las tareas programadas salen como paradas', function () {
    expect(appStatusCheck('scheduler')['state'])->toBe('error')
        ->and(appStatusCheck('scheduler')['summary'])->toContain('Sin señal')
        ->and(appStatusCheck('queue')['state'])->toBe('warning');
});

test('la tarea programada deja su latido y encola el de la cola', function () {
    Queue::fake();

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'latido-estado');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');

    $event->run(app());

    Queue::assertPushed(QueueHeartbeat::class);
    expect(appStatusCheck('scheduler')['state'])->toBe('ok');

    (new QueueHeartbeat)->handle(app(AppStatus::class));
    expect(appStatusCheck('queue')['state'])->toBe('ok');
});

test('latidos viejos: tareas paradas y cola sin comprobar, o cola parada', function () {
    $status = app(AppStatus::class);
    $status->recordSchedulerBeat();
    $status->recordQueueBeat();

    $this->travel(10)->minutes();
    expect(appStatusCheck('scheduler'))->state->toBe('error')
        ->summary->toContain('Paradas desde')
        ->and(appStatusCheck('queue'))->state->toBe('warning')
        ->summary->toContain('No se puede comprobar');

    // Las tareas vuelven pero la cola no atiende su latido.
    $status->recordSchedulerBeat();
    expect(appStatusCheck('scheduler')['state'])->toBe('ok')
        ->and(appStatusCheck('queue'))->state->toBe('error')
        ->summary->toContain('Parados desde');
});

test('un envío esperando mucho en la cola principal es un fallo; en la de descripciones no', function () {
    $status = app(AppStatus::class);
    $status->recordSchedulerBeat();
    $status->recordQueueBeat();

    pendingJob('descriptions', 600);
    pendingJob('default', 2);
    expect(appStatusCheck('queue')['state'])->toBe('ok');

    pendingJob('default', 30);
    expect(appStatusCheck('queue'))->state->toBe('error')
        ->summary->toContain('esperando');
});

test('cola síncrona: nada que comprobar', function () {
    config(['queue.default' => 'sync']);

    expect(appStatusCheck('queue')['state'])->toBe('ok');
});

test('los envíos fallidos se listan con su motivo y se pueden vaciar', function () {
    DB::table('failed_jobs')->insert([
        [
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendAccountPush']),
            'exception' => "RuntimeException: push rechazado\n#0 /var/www/app.php(12)",
            'failed_at' => now()->subDays(10),
        ],
        [
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Notifications\\ProblemReported']),
            'exception' => 'Symfony\\Component\\Mailer\\Exception\\TransportException: Connection refused',
            'failed_at' => now()->subHour(),
        ],
    ]);

    $report = app(AppStatus::class)->report();
    expect($report['failed']['total'])->toBe(2)
        ->and($report['failed']['recent'][0])->toMatchArray([
            'job' => 'ProblemReported',
            'error' => 'Symfony\\Component\\Mailer\\Exception\\TransportException: Connection refused',
        ])
        ->and($report['failed']['recent'][1]['error'])->toBe('RuntimeException: push rechazado')
        ->and(appStatusCheck('failed'))->state->toBe('warning')
        ->summary->toBe('2 envíos han fallado, 1 en la última semana.');

    $this->actingAs($this->admin)
        ->from('/settings/estado')
        ->delete('/settings/estado/fallos')
        ->assertRedirect('/settings/estado');

    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(appStatusCheck('failed')['state'])->toBe('ok');
});

test('avisa si el correo, los avisos al móvil o la depuración están mal configurados', function () {
    expect(appStatusCheck('mail')['state'])->toBe('ok')
        ->and(appStatusCheck('push')['state'])->toBe('ok');

    config(['mail.default' => 'log', 'services.webpush.private_key' => null]);
    expect(appStatusCheck('mail')['state'])->toBe('error')
        ->and(appStatusCheck('push')['state'])->toBe('warning');

    config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com']);
    expect(appStatusCheck('mail')['state'])->toBe('warning');

    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    expect(appStatusCheck('debug')['state'])->toBe('error');
    config(['app.debug' => false]);
    expect(appStatusCheck('debug')['state'])->toBe('ok');
});

test('el administrador ve «Estado de la app» en su menú; los demás no', function () {
    $this->actingAs($this->admin)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('can_discover_games', true));
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('can_discover_games', false));
});
