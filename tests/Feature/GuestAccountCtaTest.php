<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'contact_email' => 'ana@example.com', 'is_active' => true]);
    $this->miki = Player::create(['created_by' => $this->owner->id, 'name' => 'Miki', 'is_active' => true]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
    ]);
    $this->anaInvite = $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana', 'first_game' => 'yes', 'responded_at' => now()]);
    $this->mikiInvite = $this->meetup->invitations()->create(['player_id' => $this->miki->id, 'display_name' => 'Miki', 'first_game' => 'yes', 'responded_at' => now()]);

    $this->registerPlay = function (): void {
        $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);
        $play = Play::create(['created_by' => $this->owner->id, 'game_id' => $game->id, 'meetup_id' => $this->meetup->id, 'played_at' => $this->meetup->starts_on->toDateString()]);
        $play->players()->attach([$this->ana->id => ['is_winner' => true], $this->miki->id => ['is_winner' => false]]);
    };

    $this->accountUrl = fn (MeetupInvitation $invite) => route('meetups.public.guest.account', [
        'token' => $this->meetup->public_token,
        'invitation' => $invite->id,
        'credential' => MeetupPersonalLink::credential($this->meetup, $invite),
    ], false);
});

it('offers to create an account only once the play is registered', function () {
    $this->get(MeetupPersonalLink::url($this->meetup, $this->anaInvite))
        ->assertInertia(fn (Assert $page) => $page->where('journey.account_url', null));

    ($this->registerPlay)();

    $this->get(MeetupPersonalLink::url($this->meetup, $this->anaInvite))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.phase', 'play')
            ->where('journey.account_url', ($this->accountUrl)($this->anaInvite)));
});

it('does not offer it without an email or with an account', function () {
    ($this->registerPlay)();

    $this->get(MeetupPersonalLink::url($this->meetup, $this->mikiInvite))
        ->assertInertia(fn (Assert $page) => $page->where('journey.account_url', null));

    User::factory()->create(['profile_player_id' => $this->ana->id]);

    $this->get(MeetupPersonalLink::url($this->meetup, $this->anaInvite))
        ->assertInertia(fn (Assert $page) => $page->where('journey.account_url', null));
});

it('creates the invitation with the saved email and opens the join page', function () {
    $response = $this->post(($this->accountUrl)($this->anaInvite));

    $row = DB::table('player_account_invitations')->where('player_id', $this->ana->id)->first();
    expect($row->email)->toBe('ana@example.com');

    $location = (string) $response->headers->get('Location');
    expect($location)->toContain('/join/')
        ->and(hash_equals($row->token_hash, hash('sha256', basename($location))))->toBeTrue();

    $this->get($location)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('join/show')
            ->where('invitation.email_hint', 'a•••@example.com'));
});

it('refuses guests without email and wrong credentials', function () {
    $this->post(($this->accountUrl)($this->mikiInvite))->assertNotFound();

    $this->post(route('meetups.public.guest.account', [
        'token' => $this->meetup->public_token,
        'invitation' => $this->anaInvite->id,
        'credential' => str_repeat('a', 64),
    ]))->assertNotFound();

    expect(DB::table('player_account_invitations')->count())->toBe(0);
});
