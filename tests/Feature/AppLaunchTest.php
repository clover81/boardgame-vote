<?php

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Player;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);

    $this->makeMeetup = function (string $startsOn, string $status = 'open', ?User $owner = null): array {
        $meetup = Meetup::create([
            'created_by' => ($owner ?? $this->owner)->id,
            'name' => 'Quedada '.$startsOn,
            'starts_on' => $startsOn,
            'status' => $status,
        ]);
        $player = $owner === null
            ? $this->ana
            : Player::create(['created_by' => $owner->id, 'name' => 'Ana', 'is_active' => true]);
        $invite = $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => 'Ana']);

        return [$meetup, $invite];
    };

    $this->appPath = fn (Meetup $meetup, MeetupInvitation $invite): string => str_replace(
        '/voy/',
        '/app/',
        (string) parse_url(MeetupPersonalLink::shortUrl($meetup, $invite), PHP_URL_PATH)
    );
});

it('sends the organiser to the dashboard when the app opens', function () {
    $this->actingAs($this->owner)->get('/app')->assertRedirect(route('dashboard'));
});

it('shows a welcome page instead of the login form to guests without a link', function () {
    $this->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('app/start')->missing('expired'));
});

it('opens the guest personal link from the installed app', function () {
    [$meetup, $invite] = ($this->makeMeetup)('2026-12-20');

    $this->get(($this->appPath)($meetup, $invite))
        ->assertRedirect(MeetupPersonalLink::url($meetup, $invite))
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('jumps to the newest meetup of the same organiser', function () {
    [$old, $oldInvite] = ($this->makeMeetup)('2026-12-01', 'closed');
    [$new, $newInvite] = ($this->makeMeetup)('2026-12-20');
    ($this->makeMeetup)('2026-12-30', 'draft');
    ($this->makeMeetup)('2027-01-05', 'cancelled');
    ($this->makeMeetup)('2027-01-10', 'open', User::factory()->create());

    $this->get(($this->appPath)($old, $oldInvite))
        ->assertRedirect(MeetupPersonalLink::url($new, $newInvite));
});

it('explains when the personal link is no longer valid', function () {
    [$meetup, $invite] = ($this->makeMeetup)('2026-12-20');
    $path = ($this->appPath)($meetup, $invite);
    $invite->forceFill(['response_token_hash' => hash('sha256', 'rotated')])->save();

    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('app/start')->where('expired', true));
});

it('serves a manifest whose start url is the guest link', function () {
    [$meetup, $invite] = ($this->makeMeetup)('2026-12-20');
    $path = ($this->appPath)($meetup, $invite);

    $this->get($path.'/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('start_url', $path)
        ->assertJsonPath('id', '/app/invitado')
        ->assertJsonPath('short_name', 'Clover')
        ->assertJsonMissingPath('shortcuts');
});

it('refuses a manifest for a wrong code', function () {
    [, $invite] = ($this->makeMeetup)('2026-12-20');

    $this->get('/app/'.$invite->id.'/'.str_repeat('a', 43).'/manifest.webmanifest')->assertNotFound();
});

it('links the guest manifest from the personal page', function () {
    [$meetup, $invite] = ($this->makeMeetup)('2026-12-20');

    $this->get(MeetupPersonalLink::url($meetup, $invite))
        ->assertOk()
        ->assertSee('rel="manifest" href="'.($this->appPath)($meetup, $invite).'/manifest.webmanifest"', false);
});

it('keeps the generic manifest elsewhere', function () {
    $this->get('/app')->assertSee('href="/site.webmanifest?v=2"', false);
});

it('opens the next meetup instead of the furthest one', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    [$weekly, $weeklyInvite] = ($this->makeMeetup)('2026-12-15', 'closed');
    ($this->makeMeetup)('2026-12-20', 'closed');
    [$kings, $kingsInvite] = ($this->makeMeetup)('2027-01-06', 'closed');

    $this->get(($this->appPath)($kings, $kingsInvite))
        ->assertRedirect(MeetupPersonalLink::url($weekly, $weeklyInvite));
});

it('prefers today, then a meetup with something pending, then the next one, then the last one held', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-10', 'closed');

    // Solo una ya celebrada: esa.
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($past, $pastInvite));

    [$next, $nextInvite] = ($this->makeMeetup)('2026-12-15', 'closed');
    [$pending, $pendingInvite] = ($this->makeMeetup)('2026-12-20', 'open');

    // La del 20 está abierta y aún no ha confirmado: va antes que la del 15.
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($pending, $pendingInvite));

    $pendingInvite->forceFill(['responded_at' => now()])->save();
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($next, $nextInvite));

    [$today, $todayInvite] = ($this->makeMeetup)('2026-12-14', 'closed');
    $pendingInvite->forceFill(['responded_at' => null])->save();
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($today, $todayInvite));
});

it('does not prefer an open meetup whose response deadline has passed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-10', 'closed');
    [$next, $nextInvite] = ($this->makeMeetup)('2026-12-15', 'closed');
    [$expired] = ($this->makeMeetup)('2026-12-20', 'open');
    $expired->update(['response_deadline_at' => now()->subHour()]);

    // Sin confirmar, pero ya no puede: no es algo pendiente.
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($next, $nextInvite));
});
