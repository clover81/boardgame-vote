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
