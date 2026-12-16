<?php

use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->friend = User::factory()->create([
        'name' => 'Miki',
    ]);

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);
});

test('la ficha muestra el estado de la cuenta vinculada', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->owner)
        ->get(route('players.show', $this->player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.account.name', 'Miki')
            ->where('accountLink.account.verified', true)
            ->where('accountLink.account.share_statistics', true)
            ->where('accountLink.conflict', false)
            ->missing('accountLink.account.email')
            ->missing('accountLink.account.password')
        );
});

test('la ficha muestra que el jugador no tiene cuenta', function () {
    $this->actingAs($this->owner)
        ->get(route('players.show', $this->player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.account', null)
            ->where('accountLink.pending', null)
            ->where('accountLink.invitation_url', null)
        );
});

test('el amigo no puede administrar su ficha en una cuenta ajena', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->friend)
        ->get(route('players.show', $this->player))
        ->assertForbidden();
});

test('el enlace generado aparece solo en su jugador', function () {
    $other = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Otro amigo',
        'is_active' => true,
    ]);

    $this->actingAs($this->owner)
        ->post(route('players.account.invite', $this->player), [
            'email' => $this->friend->email,
            'share_statistics' => true,
        ])
        ->assertSessionHasNoErrors();

    $generated = session('player_account_invitation');

    $this->withSession([
        'player_account_invitation' => $generated,
    ])->get(route('players.show', $other))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.invitation_url', null)
        );

    $this->withSession([
        'player_account_invitation' => $generated,
    ])->get(route('players.show', $this->player))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page) => $page
            ->where(
                'accountLink.invitation_url',
                url('/join/'.$generated['token'])
            )
            ->where(
                'accountLink.pending.email',
                $this->friend->email
            )
        );
});

test('las vinculaciones ambiguas no muestran datos de cuentas', function () {
    foreach ([$this->friend, User::factory()->create()] as $user) {
        $user->forceFill([
            'profile_player_id' => $this->player->id,
        ])->save();
    }

    $this->actingAs($this->owner)
        ->get(route('players.show', $this->player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.conflict', true)
            ->where('accountLink.account', null)
        );
});

test('un enlace regenerado no vuelve a mostrarse desde una sesion antigua', function () {
    $service = app(PlayerAccountLinkService::class);

    $oldToken = $service->invite(
        $this->owner,
        $this->player,
        $this->friend->email,
        true
    );

    $service->invite(
        $this->owner,
        $this->player,
        $this->friend->email,
        true
    );

    $this->actingAs($this->owner)
        ->withSession([
            'player_account_invitation' => [
                'player_id' => $this->player->id,
                'token' => $oldToken,
            ],
        ])
        ->get(route('players.show', $this->player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.invitation_url', null)
            ->where(
                'accountLink.pending.email',
                $this->friend->email
            )
        );
});

test('revocar una invitacion pendiente de un jugador inactivo impide su uso al reactivarlo', function () {
    $service = app(PlayerAccountLinkService::class);
    $token = $service->invite($this->owner, $this->player, $this->friend->email, true);
    $this->player->update(['is_active' => false]);
    $this->actingAs($this->owner)
        ->delete(route('players.account.invitation.revoke', $this->player))
        ->assertSessionHasNoErrors();
    $this->player->update(['is_active' => true]);
    $this->get(route('players.account.join', $token))->assertNotFound();
});

test('regenerar una invitación conserva la opción de estadísticas al volver a abrir la ficha', function (bool $share) {
    $show = route('players.show', $this->player);
    $invite = route('players.account.invite', $this->player);
    $this->actingAs($this->owner);
    $version = $this->get($show)->inertiaProps('accountLink.version');
    $this->post($invite, [
        'email' => $this->friend->email,
        'share_statistics' => $share,
        'account_version' => $version,
    ])->assertSessionHasNoErrors();

    $this->get($show)->assertOk();
    $panel = $this->get($show)->inertiaProps('accountLink');
    expect($panel['pending']['share_statistics'])->toBe($share)
        ->and($panel['pending'])->not->toHaveKey('token_hash')
        ->and($panel['invitation_url'])->toBeNull()
        ->and($panel['version'])->not->toBe($version);

    $this->post($invite, [
        'email' => $panel['pending']['email'],
        'share_statistics' => $panel['pending']['share_statistics'],
        'account_version' => $panel['version'],
    ])->assertSessionHasNoErrors();
    $token = session('player_account_invitation')['token'];
    $this->actingAs($this->friend)->post(route('players.account.accept', $token))->assertSessionHasNoErrors();
    expect($this->friend->fresh()->group_statistics_player_id)->toBe($share ? $this->player->id : null);
})->with([false, true]);

test('una ficha anterior no revoca ni sustituye una invitación regenerada', function (string $action) {
    $service = app(PlayerAccountLinkService::class);
    $service->invite($this->owner, $this->player, $this->friend->email, false);
    $show = route('players.show', $this->player);
    $version = $this->actingAs($this->owner)->get($show)->inertiaProps('accountLink.version');
    $current = $service->invite($this->owner, $this->player, $this->friend->email, false);

    $this->from($show);
    $response = $action === 'revocar'
        ? $this->delete(route('players.account.invitation.revoke', $this->player), ['account_version' => $version])
        : $this->post(route('players.account.invite', $this->player), [
            'account_version' => $version,
            'email' => $this->friend->email,
            'share_statistics' => true,
        ]);
    $response->assertSessionHasErrors('account_version');
    $this->assertDatabaseHas('player_account_invitations', [
        'player_id' => $this->player->id,
        'token_hash' => hash('sha256', $current),
        'share_statistics' => false,
    ]);
})->with(['revocar', 'regenerar']);

test('una ficha antigua no cambia permisos ni desvincula a otra cuenta', function (string $action) {
    $this->friend->forceFill(['profile_player_id' => $this->player->id])->save();
    $show = route('players.show', $this->player);
    $version = $this->actingAs($this->owner)->get($show)->inertiaProps('accountLink.version');
    $this->friend->forceFill(['profile_player_id' => null])->save();
    $new = User::factory()->create(['name' => $this->friend->name]);
    $new->forceFill(['profile_player_id' => $this->player->id])->save();

    $this->from($show);
    $response = $action === 'desvincular'
        ? $this->delete(route('players.account.unlink', $this->player), ['account_version' => $version])
        : $this->patch(route('players.account.update', $this->player), [
            'account_version' => $version,
            'share_statistics' => true,
        ]);
    $response->assertSessionHasErrors('account_version');
    expect($new->fresh()->profile_player_id)->toBe($this->player->id)
        ->and($new->fresh()->group_statistics_player_id)->toBeNull();

    $current = $this->get($show)->inertiaProps('accountLink.version');
    $this->patch(route('players.account.update', $this->player), [
        'account_version' => $current,
        'share_statistics' => true,
    ])->assertSessionHasNoErrors();
    expect($new->fresh()->group_statistics_player_id)->toBe($this->player->id);
})->with(['desvincular', 'compartir']);

test('una ficha de Inertia sin versión no puede desvincular la cuenta', function () {
    $this->friend->forceFill(['profile_player_id' => $this->player->id])->save();
    $this->actingAs($this->owner)
        ->from(route('players.show', $this->player))
        ->withHeader('X-Inertia', 'true')
        ->delete(route('players.account.unlink', $this->player))
        ->assertSessionHasErrors('account_version');

    expect($this->friend->fresh()->profile_player_id)->toBe($this->player->id);
});

test('la ficha detecta un cambio de permisos aunque siga vinculada la misma cuenta', function () {
    $this->friend->forceFill(['profile_player_id' => $this->player->id])->save();
    $show = route('players.show', $this->player);
    $version = $this->actingAs($this->owner)->get($show)->inertiaProps('accountLink.version');
    $this->friend->forceFill(['group_statistics_player_id' => $this->player->id])->save();

    $this->from($show)->withHeader('X-Inertia', 'true')
        ->patch(route('players.account.update', $this->player), [
            'account_version' => $version,
            'share_statistics' => false,
        ])->assertSessionHasErrors('account_version');

    expect($this->friend->fresh()->group_statistics_player_id)->toBe($this->player->id);
});
