<?php

use App\Models\Player;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->friend = User::factory()->create([
        'email' => 'miki@example.test',
    ]);

    $this->outsider = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->invite = function (bool $share = true) {
        $this->actingAs($this->owner)
            ->post(route('players.account.invite', $this->player), [
                'email' => $this->friend->email,
                'share_statistics' => $share,
            ])
            ->assertSessionHasNoErrors();

        return session('player_account_invitation')['token'];
    };
});

test('la invitacion almacena el hash y tiene caducidad', function () {
    $token = ($this->invite)();

    $invitation = DB::table('player_account_invitations')->sole();

    expect(strlen($token))->toBe(64)
        ->and($invitation->token_hash)
        ->toBe(hash('sha256', $token))
        ->and($invitation->email)->toBe($this->friend->email)
        ->and($invitation->consumed_at)->toBeNull();

    expect(
        CarbonImmutable::parse($invitation->expires_at)->isFuture()
    )->toBeTrue();
});

test('el amigo puede vincularse y recibir permiso', function () {
    $token = ($this->invite)();

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('statistics.index'));

    $user = $this->friend->fresh();

    expect((int) $user->profile_player_id)->toBe($this->player->id)
        ->and((int) $user->group_statistics_player_id)
        ->toBe($this->player->id);

    expect(
        DB::table('player_account_invitations')->sole()->consumed_at
    )->not->toBeNull();
});

test('la invitacion es de un solo uso', function () {
    $token = ($this->invite)();

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertSessionHasNoErrors();

    $this->post(route('players.account.accept', $token))
        ->assertStatus(410);
});

test('otra cuenta no puede reclamar la invitacion', function () {
    $token = ($this->invite)();

    $this->actingAs($this->outsider)
        ->post(route('players.account.accept', $token))
        ->assertForbidden();

    expect($this->outsider->fresh()->profile_player_id)->toBeNull();
});

test('el correo debe estar verificado', function () {
    $token = ($this->invite)();

    $this->friend->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($this->friend->fresh())
        ->post(route('players.account.accept', $token))
        ->assertForbidden();

    expect($this->friend->fresh()->profile_player_id)->toBeNull();
});

test('la invitacion caducada no permite vincularse', function () {
    $token = ($this->invite)();

    DB::table('player_account_invitations')
        ->update(['expires_at' => now()->subMinute()]);

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertStatus(410);
});

test('regenerar una invitacion invalida el enlace anterior', function () {
    $old = ($this->invite)();
    $new = ($this->invite)();

    expect($old)->not->toBe($new);

    $this->assertDatabaseCount('player_account_invitations', 1);

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $old))
        ->assertNotFound();

    $this->post(route('players.account.accept', $new))
        ->assertSessionHasNoErrors();
});

test('el propietario puede revocar una invitacion pendiente', function () {
    $token = ($this->invite)();

    $this->delete(route(
        'players.account.invitation.revoke',
        $this->player
    ))->assertSessionHasNoErrors();

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertNotFound();
});

test('se puede vincular sin compartir estadisticas', function () {
    $token = ($this->invite)(false);

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertSessionHasNoErrors();

    expect((int) $this->friend->fresh()->profile_player_id)
        ->toBe($this->player->id)
        ->and($this->friend->fresh()->group_statistics_player_id)
        ->toBeNull();
});

test('el propietario puede habilitar estadisticas de una cuenta vinculada', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->owner)
        ->patch(route('players.account.update', $this->player), [
            'share_statistics' => true,
        ])
        ->assertSessionHasNoErrors();

    expect((int) $this->friend->fresh()->group_statistics_player_id)
        ->toBe($this->player->id);
});

test('retirar el permiso conserva el jugador y el meeple', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->owner)
        ->patch(route('players.account.update', $this->player), [
            'share_statistics' => false,
        ])
        ->assertSessionHasNoErrors();

    expect((int) $this->friend->fresh()->profile_player_id)
        ->toBe($this->player->id)
        ->and($this->friend->fresh()->group_statistics_player_id)
        ->toBeNull();

    expect(
        app(GroupStatisticsService::class)
            ->forUser($this->friend->fresh())
    )->toBeNull();
});

test('desvincular conserva ambas cuentas y el jugador', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->owner)
        ->delete(route('players.account.unlink', $this->player))
        ->assertSessionHasNoErrors();

    expect($this->friend->fresh()->profile_player_id)->toBeNull()
        ->and($this->friend->fresh()->group_statistics_player_id)
        ->toBeNull();

    $this->assertDatabaseHas('players', [
        'id' => $this->player->id,
        'name' => 'Miki',
    ]);

    $this->assertDatabaseHas('users', [
        'id' => $this->friend->id,
    ]);
});

test('un usuario no puede administrar vinculaciones ajenas', function () {
    $this->actingAs($this->outsider)
        ->post(route('players.account.invite', $this->player), [
            'email' => $this->friend->email,
            'share_statistics' => true,
        ])->assertForbidden();

    $this->patch(route('players.account.update', $this->player), [
        'share_statistics' => true,
    ])->assertForbidden();

    $this->delete(route('players.account.unlink', $this->player))
        ->assertForbidden();

    $this->delete(route(
        'players.account.invitation.revoke',
        $this->player
    ))->assertForbidden();
});

test('no se puede invitar a un jugador ya vinculado', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
    ])->save();

    $this->actingAs($this->owner)
        ->post(route('players.account.invite', $this->player), [
            'email' => $this->outsider->email,
            'share_statistics' => true,
        ])
        ->assertSessionHasErrors('email');

    $this->assertDatabaseCount('player_account_invitations', 0);
});

test('no se permite sustituir el jugador que representa una cuenta', function () {
    $otherPlayer = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Otro amigo',
        'is_active' => true,
    ]);

    $this->friend->forceFill([
        'profile_player_id' => $otherPlayer->id,
    ])->save();

    $token = ($this->invite)();

    $this->actingAs($this->friend)
        ->post(route('players.account.accept', $token))
        ->assertSessionHasErrors('invitation');

    expect((int) $this->friend->fresh()->profile_player_id)
        ->toBe($otherPlayer->id);
});

test('un jugador inactivo no puede recibir nuevas vinculaciones', function () {
    $this->player->update(['is_active' => false]);

    $this->actingAs($this->owner)
        ->post(route('players.account.invite', $this->player), [
            'email' => $this->friend->email,
            'share_statistics' => true,
        ])
        ->assertForbidden();
});

test('se pueden retirar permisos de un jugador inactivo', function () {
    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->player->update([
        'is_active' => false,
    ]);

    $this->actingAs($this->owner)
        ->patch(route('players.account.update', $this->player), [
            'share_statistics' => false,
        ])
        ->assertSessionHasNoErrors();

    expect($this->friend->fresh()->group_statistics_player_id)
        ->toBeNull();

    $this->player->update([
        'is_active' => true,
    ]);

    expect(
        app(GroupStatisticsService::class)
            ->forUser($this->friend->fresh())
    )->toBeNull();
});
