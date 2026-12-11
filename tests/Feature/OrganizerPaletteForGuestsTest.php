<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.original_palette_user_id' => null]);
    $this->withoutVite();

    $this->guestPage = function (User $owner): string {
        $meetup = Meetup::create([
            'created_by' => $owner->id,
            'name' => 'Viernes de juegos',
            'starts_on' => now()->addWeek()->toDateString(),
            'status' => 'open',
        ]);
        $player = Player::create(['created_by' => $owner->id, 'name' => 'Ana', 'is_active' => true]);
        $invite = $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => 'Ana']);

        return MeetupPersonalLink::url($meetup, $invite);
    };
});

it('shows guests the palette their organiser chose', function (string $palette) {
    $owner = User::factory()->create(['ui_palette' => $palette]);

    $this->get(($this->guestPage)($owner))
        ->assertOk()
        ->assertSee('data-ui-palette="'.$palette.'"', false)
        ->assertInertia(fn (Assert $page) => $page->where('ui_palette', $palette));
})->with(['original', 'calm-blue']);

it('keeps the organiser palette even when another account opens the link', function () {
    $owner = User::factory()->create(['ui_palette' => 'calm-blue']);
    $visitor = User::factory()->create(['ui_palette' => 'original']);

    $this->actingAs($visitor)->get(($this->guestPage)($owner))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('ui_palette', 'calm-blue'));
});

it('shows the public catalog with its owner palette', function () {
    $owner = User::factory()->create(['ui_palette' => 'calm-blue']);
    $owner->forceFill(['catalog_share_token' => '12345678-1234-4abc-8abc-1234567890ab'])->save();

    $this->get('/catalog/12345678-1234-4abc-8abc-1234567890ab')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('ui_palette', 'calm-blue'));
});

it('keeps the visitor palette on pages without an owner', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('ui_palette', 'original'));
});
