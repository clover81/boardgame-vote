<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'contact_email' => 'ana@example.com', 'contact_phone' => '612345678', 'is_active' => true]);
    $this->miki = Player::create(['created_by' => $this->owner->id, 'name' => 'Miki', 'is_active' => true]);
    $this->leo = Player::create(['created_by' => $this->owner->id, 'name' => 'Leo', 'contact_email' => 'leo@example.com', 'is_active' => true]);
    User::factory()->create(['profile_player_id' => $this->leo->id]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now()->addDays(3)->toDateString(),
        'status' => 'open',
    ]);
    $this->anaInvite = $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    $this->mikiInvite = $this->meetup->invitations()->create(['player_id' => $this->miki->id, 'display_name' => 'Miki']);
    $this->leoInvite = $this->meetup->invitations()->create(['player_id' => $this->leo->id, 'display_name' => 'Leo']);
    $this->external = $this->meetup->invitations()->create(['player_id' => null, 'display_name' => 'Invitado']);

    $this->inviteUrl = fn ($invite) => route('meetups.guests.account-invitation', ['meetup' => $this->meetup->id, 'invitation' => $invite->id]);
});

it('shows the account status of each guest to the organiser', function () {
    DB::table('player_account_invitations')->insert([
        'player_id' => $this->miki->id, 'email' => 'miki@example.com', 'token_hash' => hash('sha256', 'x'),
        'share_statistics' => true, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations', function ($list) {
                $byName = collect($list)->keyBy('display_name');

                return $byName['Ana']['account_status'] === 'none'
                    && $byName['Ana']['can_invite_account'] === true
                    && $byName['Miki']['account_status'] === 'pending'
                    && $byName['Miki']['can_invite_account'] === false
                    && $byName['Leo']['account_status'] === 'linked'
                    && $byName['Invitado']['account_status'] === null;
            })
            ->where('accountInvite', null));
});

it('creates the account invitation with the saved email and shows the link once', function () {
    $response = $this->actingAs($this->owner)->post(($this->inviteUrl)($this->anaInvite));

    $response->assertRedirect(route('meetups.show', $this->meetup));

    $row = DB::table('player_account_invitations')->where('player_id', $this->ana->id)->first();
    expect($row->email)->toBe('ana@example.com')
        ->and((bool) $row->share_statistics)->toBeTrue();

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountInvite.invitation_id', $this->anaInvite->id)
            ->where('accountInvite.url', fn (string $url) => str_contains($url, '/join/')
                && hash_equals($row->token_hash, hash('sha256', basename($url))))
            ->where('invitations', fn ($list) => collect($list)->firstWhere('display_name', 'Ana')['account_status'] === 'pending'));

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('accountInvite', null));
});

it('asks for the email when the player has none', function () {
    $this->actingAs($this->owner)
        ->from(route('meetups.show', $this->meetup))
        ->post(($this->inviteUrl)($this->mikiInvite))
        ->assertRedirect(route('meetups.show', $this->meetup))
        ->assertSessionHas('error');

    expect(DB::table('player_account_invitations')->where('player_id', $this->miki->id)->exists())->toBeFalse();
});

it('refuses players that already have an account', function () {
    $this->actingAs($this->owner)
        ->post(($this->inviteUrl)($this->leoInvite))
        ->assertSessionHasErrors('email');
});

it('refuses guests without a player and other organisers', function () {
    $this->actingAs($this->owner)->post(($this->inviteUrl)($this->external))->assertNotFound();
    $this->actingAs(User::factory()->create())->post(($this->inviteUrl)($this->anaInvite))->assertForbidden();
});
