<?php

use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    Notification::fake();

    $this->owner = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Antonio',
        'color' => 'green',
        'is_active' => true,
    ]);

    $this->email = 'antonio@example.test';

    $this->token = app(PlayerAccountLinkService::class)
        ->invite(
            $this->owner,
            $this->player,
            $this->email,
            true
        );

    $this->payload = [
        'name' => 'Antonio',
        'email' => $this->email,
        'password' => 'Password-12345!',
        'password_confirmation' => 'Password-12345!',
        'ui_palette' => 'original',
    ];
});

test('la invitacion muestra el registro sin revelar el correo destinatario', function () {
    $this->get(route('players.account.join', $this->token))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDontSee($this->email)
        ->assertInertia(fn (Assert $page) => $page
            ->component('join/show')
            ->where('invitation.player_name', 'Antonio')
            ->where('invitation.share_statistics', true)
            ->where('account', null)
            ->where('available', true)
            ->missing('invitation.email')
        );
});

test('el registro conserva la interfaz elegida y envia la verificacion', function () {
    $response = $this->post(
        route('players.account.register', $this->token),
        $this->payload
    )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('players.account.join', $this->token)
        );

    $user = User::query()
        ->where('email', $this->email)
        ->sole();

    $this->assertAuthenticatedAs($user);
    // Sesión recordada: en el móvil no se cierra sola a las dos horas.
    $response->assertCookie(Auth::guard()->getRecallerName());
    expect($user->fresh()->remember_token)->not->toBeNull();

    expect($user->ui_palette)->toBe('original')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->profile_player_id)->toBeNull()
        ->and($user->group_statistics_player_id)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);

    expect(
        DB::table('player_account_invitations')->sole()->consumed_at
    )->toBeNull();
});

test('la cuenta puede verificar el correo y aceptar la invitacion', function () {
    $this->post(
        route('players.account.register', $this->token),
        $this->payload
    )->assertSessionHasNoErrors();

    $user = User::query()
        ->where('email', $this->email)
        ->sole();

    $this->post(route('players.account.accept', $this->token))
        ->assertForbidden();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(30),
        [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]
    );

    $this->get($verificationUrl)->assertRedirect(
        route('players.account.join', $this->token)
    );

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user->fresh())
        ->post(route('players.account.accept', $this->token))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('statistics.index'));

    expect((int) $user->fresh()->profile_player_id)
        ->toBe($this->player->id)
        ->and((int) $user->fresh()->group_statistics_player_id)
        ->toBe($this->player->id);
});

test('una invitacion no permite registrar un correo distinto', function () {
    $payload = array_replace($this->payload, [
        'email' => 'otro@example.test',
    ]);

    $this->post(
        route('players.account.register', $this->token),
        $payload
    )->assertSessionHasErrors('email');

    $this->assertGuest();

    $this->assertDatabaseMissing('users', [
        'email' => 'otro@example.test',
    ]);
});

test('una invitacion caducada no permite registrar cuentas', function () {
    DB::table('player_account_invitations')
        ->update(['expires_at' => now()->subMinute()]);

    $this->post(
        route('players.account.register', $this->token),
        $this->payload
    )->assertStatus(410);

    $this->assertDatabaseMissing('users', [
        'email' => $this->email,
    ]);
});

test('una invitacion regenerada invalida el registro anterior', function () {
    app(PlayerAccountLinkService::class)->invite(
        $this->owner,
        $this->player,
        $this->email,
        true
    );

    $this->post(
        route('players.account.register', $this->token),
        $this->payload
    )->assertNotFound();

    $this->assertDatabaseMissing('users', [
        'email' => $this->email,
    ]);
});

test('una cuenta existente debe iniciar sesion en lugar de duplicarse', function () {
    $existing = User::factory()->create([
        'email' => $this->email,
    ]);

    $this->post(
        route('players.account.register', $this->token),
        $this->payload
    )->assertSessionHasErrors('email');

    $this->assertGuest();

    expect(
        User::query()->where('email', $this->email)->count()
    )->toBe(1);

    $this->actingAs($existing)
        ->post(route('players.account.accept', $this->token))
        ->assertSessionHasNoErrors();

    expect((int) $existing->fresh()->profile_player_id)
        ->toBe($this->player->id);
});

test('el inicio de sesion conserva el destino de la invitacion', function () {
    $this->get(
        route('players.account.login', $this->token)
    )
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'url.intended',
            route('players.account.join', $this->token)
        );
});

test('una sesion existente no puede registrar otra cuenta', function () {
    $this->actingAs($this->owner)
        ->post(
            route('players.account.register', $this->token),
            $this->payload
        )->assertForbidden();

    $this->assertDatabaseMissing('users', [
        'email' => $this->email,
    ]);
});

test('el registro general permanece deshabilitado', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/register', $this->payload)
        ->assertNotFound();
});
