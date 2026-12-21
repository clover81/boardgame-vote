<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create(['name' => 'Clover']);
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sesión del viernes',
        'starts_on' => now()->addWeek()->toDateString(),
        'status' => 'open',
    ]);
    $this->invite = $this->meetup->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana']);

    // Enlaces que ya le habían llegado antes de quitarle.
    $this->personal = (string) parse_url(MeetupPersonalLink::url($this->meetup, $this->invite), PHP_URL_PATH);
    $this->short = (string) parse_url(MeetupPersonalLink::shortUrl($this->meetup, $this->invite), PHP_URL_PATH);
    $this->appLink = str_replace('/voy/', '/app/', $this->short);
});

test('el enlace personal explica que ya no tiene invitación y quién organiza', function () {
    $this->invite->delete();

    $this->get($this->personal)
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('app/start')
            ->where('removed.organizer', 'Clover')
            ->where('removed.meetup', 'Sesión del viernes')
            ->missing('expired'));
});

test('el enlace corto y la app instalada también lo explican', function () {
    $this->invite->delete();

    foreach ([$this->short, $this->appLink] as $path) {
        $this->get($path)
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('app/start')
                ->where('removed', ['organizer' => null, 'meetup' => null])
                ->missing('expired'));
    }
});

test('si se borró la sesión entera tampoco hay un «no encontrado»', function () {
    $this->meetup->delete();

    $this->get($this->personal)
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->where('removed.organizer', null));
});

test('un enlace cambiado o falso no se confunde con una invitación retirada', function () {
    $wrong = str_repeat('0', 64);
    $this->get("/m/{$this->meetup->public_token}/guest/{$this->invite->id}/{$wrong}")->assertNotFound();

    // Con la invitación vigente se entra con normalidad.
    $this->get($this->personal)->assertOk()->assertInertia(fn (Assert $page) => $page->missing('removed'));

    // El organizador cambió el enlace: se le pide el nuevo.
    $this->invite->forceFill(['response_token_hash' => hash('sha256', 'rotated')])->save();
    $this->get($this->appLink)
        ->assertInertia(fn (Assert $page) => $page->where('expired', true)->missing('removed'));
    $this->get($this->personal)->assertNotFound();
});

test('quien tiene cuenta y abre la app va a su panel', function () {
    $this->invite->delete();

    $this->actingAs($this->owner)->get($this->appLink)->assertRedirect(route('dashboard'));
});
