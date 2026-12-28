<?php

use App\Models\ProblemReport;
use App\Models\User;
use App\Notifications\ProblemReported;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['name' => 'Admin']);
    config(['auth.catalog_admin_user_id' => $this->admin->id]);
});

test('un usuario envía un aviso con la página y le llega al administrador', function () {
    $friend = User::factory()->create(['name' => 'Bea']);

    $this->actingAs($friend)
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14)')
        ->post('/settings/problema', [
            'message' => '  Al guardar la partida sale un error  ',
            'page' => '/plays/12/edit?back=%2Fplays',
        ])
        ->assertRedirect('/settings/problema')
        ->assertSessionHas('success');

    $report = ProblemReport::query()->sole();
    expect($report->user_id)->toBe($friend->id)
        ->and($report->message)->toBe('Al guardar la partida sale un error')
        ->and($report->page)->toBe('/plays/12/edit')
        ->and($report->user_agent)->toBe('Mozilla/5.0 (Linux; Android 14)');

    Notification::assertSentTo($this->admin, ProblemReported::class, function (ProblemReported $mail) {
        return $mail->reporterName === 'Bea'
            && str_contains($mail->toMail($this->admin)->render(), 'Al guardar la partida sale un error');
    });
});

test('la página solo se guarda si es de la propia app', function (string $page) {
    $this->actingAs(User::factory()->create())
        ->post('/settings/problema', ['message' => 'Falla', 'page' => $page]);

    expect(ProblemReport::query()->sole()->page)->toBeNull();
})->with(['https://otra-web.example/', '//otra-web.example', 'javascript:alert(1)', '/\\otra']);

test('un aviso vacío no se envía', function () {
    $this->actingAs(User::factory()->create())
        ->post('/settings/problema', ['message' => '   '])
        ->assertSessionHasErrors('message');

    expect(ProblemReport::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('sin administrador configurado el aviso se guarda igual', function () {
    config(['auth.catalog_admin_user_id' => null]);

    $this->actingAs(User::factory()->create())
        ->post('/settings/problema', ['message' => 'Falla'])
        ->assertRedirect('/settings/problema');

    expect(ProblemReport::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('el administrador no se avisa a sí mismo', function () {
    $this->actingAs($this->admin)->post('/settings/problema', ['message' => 'Prueba']);

    expect(ProblemReport::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('sin sesión no se puede avisar', function () {
    $this->post('/settings/problema', ['message' => 'Falla'])->assertRedirect('/login');

    expect(ProblemReport::query()->count())->toBe(0);
});

test('solo el administrador ve los avisos y los marca como resueltos', function () {
    $friend = User::factory()->create(['name' => 'Bea']);
    ProblemReport::create(['user_id' => null, 'message' => 'De una cuenta borrada'])
        ->forceFill(['created_at' => now()->subDay()])->save();
    $report = ProblemReport::create(['user_id' => $friend->id, 'message' => 'Falla', 'page' => '/plays']);

    $this->actingAs($friend)->get('/settings/problema?desde=%2Fplays')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Problem')
            ->where('page', '/plays')
            ->where('reports', null));
    $this->actingAs($friend)->patch("/settings/problema/{$report->id}")->assertForbidden();
    expect($report->fresh()->resolved_at)->toBeNull();

    $this->actingAs($this->admin)->get('/settings/problema')
        ->assertInertia(fn (Assert $page) => $page
            ->has('reports', 2)
            ->where('reports.1.reporter', 'Cuenta eliminada')
            ->where('reports.0.reporter', 'Bea')
            ->where('reports.0.message', 'Falla')
            ->where('reports.0.resolved', false));
    $this->actingAs($this->admin)->patch("/settings/problema/{$report->id}")->assertRedirect();
    expect($report->fresh()->resolved_at)->not->toBeNull();
    $this->actingAs($this->admin)->patch("/settings/problema/{$report->id}");
    expect($report->fresh()->resolved_at)->toBeNull();
});

test('la página de error ofrece avisar del problema con sesión iniciada', function () {
    $this->actingAs(User::factory()->create());

    expect(view('errors.500')->render())->toContain('Avisar de este problema')
        ->and(view('errors.404')->render())->not->toContain('Avisar de este problema');
});

test('la página del aviso no guarda ni envía tokens, credenciales ni parámetros', function (string $sent, string $kept) {
    $this->actingAs(User::factory()->create(['name' => 'Bea']))
        ->post('/settings/problema', ['message' => 'Falla', 'page' => $sent]);

    expect(ProblemReport::query()->sole()->page)->toBe($kept);
    Notification::assertSentTo($this->admin, ProblemReported::class, function (ProblemReported $mail) use ($kept) {
        $html = $mail->toMail($this->admin)->render();

        return ! str_contains($html, 'a1b2') && ! str_contains($html, 'Secreto') && str_contains($html, e($kept));
    });
})->with([
    'enlace de invitado' => ['/invitation/'.str_repeat('a1b2', 16).'/guest/7/'.str_repeat('a1b2', 16).'/journey', '/invitation/{token}/guest/7/{credential}/journey'],
    'calendario' => ['/calendario/Secreto123abcdefghijklmnopqrstuvwxyz0123.ics', '/calendario/{token}.ics'],
    'avisos del jugador' => ['/avisos/12/'.str_repeat('a1b2', 16), '/avisos/12/{token}'],
    'restablecer contraseña' => ['/reset-password/Secreto123abcdef?email=bea%40example.test', '/reset-password/{token}'],
    'parámetros' => ['/plays/12/edit?token=Secreto123&back=%2Fvote%2FSecreto9#Secreto8', '/plays/12/edit'],
    'página desconocida' => ['/no-existe/Secreto123abcdefghij/7', '/…/…/…'],
    'credencial numérica' => ['/vota/123456', '/vota/{voteToken}'],
    'votación con credencial numérica' => ['/vote/Secreto123/987654', '/vote/{token}/{voteToken}'],
    'identificador de usuario de verificación' => ['/email/verify/42/Secreto123', '/email/verify/{id}/{hash}'],
]);

test('limpiar dos veces una página da lo mismo que limpiarla una', function (string $page) {
    $once = ProblemReport::cleanPage($page);

    expect($once)->not->toBeNull()
        ->and(ProblemReport::cleanPage($once))->toBe($once);
})->with([
    '/invitation/'.str_repeat('a1b2', 16).'/guest/7/'.str_repeat('a1b2', 16).'/journey',
    '/calendario/Secreto123abcdefghijklmnopqrstuvwxyz0123.ics',
    '/vota/123456',
    '/plays/12/edit?back=%2Fplays',
    '/meetups/3',
    '/no-existe/Secreto123abcdefghij/7',
    '/plays/no-numero/edit',
    '/',
]);

test('en una página desconocida no se cuela un trozo con llaves', function () {
    expect(ProblemReport::cleanPage('/{Secreto123}/{token}'))->toBe('/…/…');
});

test('la página del aviso rechaza caracteres de control que la sacarían de la app', function (string $page) {
    $this->actingAs(User::factory()->create())
        ->post('/settings/problema', ['message' => 'Falla', 'page' => $page]);

    expect(ProblemReport::query()->sole()->page)->toBeNull();
})->with(["/\t/otra-web.example", "/\n/otra-web.example", "/\r/otra-web.example", "/\x00/otra", '/ /otra-web.example']);

test('los avisos antiguos se muestran sin tokens ni direcciones externas', function () {
    ProblemReport::create(['user_id' => null, 'message' => 'Antiguo con token', 'page' => '/vote/Secreto123abcdefghij?x=1'])
        ->forceFill(['created_at' => now()->subDay()])->save();
    ProblemReport::create(['user_id' => null, 'message' => 'Antiguo externo', 'page' => "/\t/otra-web.example"]);

    $this->actingAs($this->admin)->get('/settings/problema')
        ->assertInertia(fn (Assert $page) => $page
            ->where('reports.0.page', null)
            ->where('reports.1.page', '/vote/{token}'));
});

test('el enlace de la página de error no lleva tokens de la dirección', function () {
    $this->actingAs(User::factory()->create());
    $request = Request::create('/invitation/'.str_repeat('a1b2', 16).'?x=secretoXYZ');
    $this->app->instance('request', $request);

    $html = view('errors.500')->render();

    expect($html)->toContain('Avisar de este problema')
        ->and($html)->not->toContain('a1b2')
        ->and($html)->not->toContain('secretoXYZ')
        ->and($html)->toContain('desde='.rawurlencode('/invitation/{token}'));
});
