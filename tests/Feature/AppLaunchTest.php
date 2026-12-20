<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Player;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);

    $this->makeMeetup = function (string $startsOn, string $status = 'open', ?User $owner = null): array {
        $meetup = Meetup::create([
            'created_by' => ($owner ?? $this->owner)->id,
            'name' => 'Sesión '.$startsOn,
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

it('jumps to the next meetup of the same organiser', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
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
        ->assertJsonPath('icons.0.src', '/icons/signature-192.png')
        ->assertJsonPath('icons.2.src', '/icons/signature-maskable-512.png')
        ->assertJsonPath('icons.2.purpose', 'maskable')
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
    $this->get('/app')
        ->assertSee('href="/site.webmanifest?v=3"', false)
        ->assertSee('href="/icons/signature-180.png"', false)
        ->assertSee('href="/favicon.svg?v=6"', false)
        ->assertSee('href="/favicon.ico?v=6"', false);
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

it('does not load the whole history to pick a meetup', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    foreach (range(1, 40) as $daysAgo) {
        ($this->makeMeetup)(now()->subDays($daysAgo + 1)->toDateString(), 'closed');
    }
    [$last, $lastInvite] = ($this->makeMeetup)('2026-12-12', 'closed');

    DB::enableQueryLog();
    $this->get(($this->appPath)($last, $lastInvite))
        ->assertRedirect(MeetupPersonalLink::url($last, $lastInvite));

    // Una consulta acotada por criterio (hoy, tareas pendientes,
    // próxima y última celebrada), nunca el historial entero.
    $loaded = collect(DB::getQueryLog())
        ->filter(fn (array $q) => preg_match('/from [`"]meetup_invitations[`"] inner join/', $q['query']) === 1);
    expect($loaded)->toHaveCount(4)
        ->and($loaded->every(fn (array $q) => str_contains($q['query'], 'limit')))->toBeTrue();
});

it('prefers the next meetup where the guest still has to vote', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-10', 'closed');
    [$next, $nextInvite] = ($this->makeMeetup)('2026-12-15', 'closed');
    [$voting, $votingInvite] = ($this->makeMeetup)('2026-12-20', 'closed');
    $votingInvite->forceFill(['responded_at' => now(), 'first_game' => 'yes'])->save();

    $poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Votación',
        'token' => Str::upper(Str::random(10)),
        'status' => 'open',
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $voting->id,
        'meetup_slot' => 1,
    ]);
    $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    $poll->candidates()->create(['game_id' => Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4, 'is_active' => true])->id]);

    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($voting, $votingInvite));

    // Al cerrarse la votación ya no hay nada pendiente: la próxima.
    $poll->update(['status' => 'closed']);
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($next, $nextInvite));
});

it('finds a pending meetup behind many upcoming ones already answered', function (string $pending) {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-10', 'closed');

    // 25 sesiones por delante ya confirmadas y sin nada que hacer.
    foreach (range(1, 25) as $daysAhead) {
        [, $invite] = ($this->makeMeetup)(now()->addDays($daysAhead)->toDateString());
        $invite->forceFill(['responded_at' => now(), 'first_game' => 'yes'])->save();
    }

    // La vigesimosexta tiene algo pendiente.
    [$target, $targetInvite] = ($this->makeMeetup)('2027-01-09', $pending === 'asistencia' ? 'open' : 'closed');
    if ($pending === 'votación') {
        $targetInvite->forceFill(['responded_at' => now(), 'first_game' => 'yes'])->save();
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Votación',
            'token' => Str::upper(Str::random(10)),
            'status' => 'open',
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $target->id,
            'meetup_slot' => 1,
        ]);
        $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    }

    DB::enableQueryLog();
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($target, $targetInvite));

    // Sin consultas por cada sesión examinada.
    expect(count(DB::getQueryLog()))->toBeLessThan(15);
})->with(['asistencia', 'votación']);

it('finds the next meetup behind several from yesterday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-14', 'closed');
    ($this->makeMeetup)('2026-12-14', 'closed');
    ($this->makeMeetup)('2026-12-14', 'closed');
    foreach (range(1, 6) as $i) {
        ($this->makeMeetup)('2026-12-14', 'closed');
    }
    [$next, $nextInvite] = ($this->makeMeetup)('2026-12-17', 'closed');

    // Las de ayer entran en la consulta por el margen de zona horaria, pero
    // ya han pasado: no pueden tapar a la del 17.
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($next, $nextInvite));
});

it('finds today behind many meetups from yesterday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-14', 'closed');
    foreach (range(1, 12) as $i) {
        ($this->makeMeetup)('2026-12-14', 'closed');
    }
    [$today, $todayInvite] = ($this->makeMeetup)('2026-12-15', 'closed');
    ($this->makeMeetup)('2026-12-16', 'open');

    // Hoy va antes que la de mañana, aunque esa tenga la asistencia pendiente.
    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($today, $todayInvite));
});

it('finds a pending attendance behind meetups that no longer accept answers', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Madrid'));
    [$past, $pastInvite] = ($this->makeMeetup)('2026-12-10', 'closed');
    foreach (range(1, 6) as $i) {
        ($this->makeMeetup)('2026-12-14');
    }
    ($this->makeMeetup)('2026-12-16', 'closed');
    [$pending, $pendingInvite] = ($this->makeMeetup)('2026-12-20');

    $this->get(($this->appPath)($past, $pastInvite))
        ->assertRedirect(MeetupPersonalLink::url($pending, $pendingInvite));
});

it('orders pending attendance and votes together without loading all poll ids', function ($voteDate, $tieBreak, $voteWins) {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Madrid'));
    [$past, $original] = ($this->makeMeetup)('2026-12-10', 'closed');
    ($this->makeMeetup)('2026-12-16', 'closed');
    [$attendance, $guest] = ($this->makeMeetup)('2026-12-20');
    [$voting, $voter] = ($this->makeMeetup)($voteDate, 'closed');
    $voter->update(['responded_at' => now(), 'first_game' => 'yes']);

    $attributes = [
        'created_by' => $this->owner->id,
        'name' => 'Votación',
        'single_choice' => true,
        'ranking_slots' => 1,
    ];
    $poll = Poll::create([
        ...$attributes,
        'token' => Str::upper(Str::random(10)),
        'status' => $tieBreak ? 'closed' : 'open',
        'meetup_id' => $voting->id,
        'meetup_slot' => 1,
    ]);
    if ($tieBreak) {
        $poll = Poll::create([
            ...$attributes,
            'token' => Str::upper(Str::random(10)),
            'status' => 'open',
            'tie_break_for_poll_id' => $poll->id,
        ]);
    }
    $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);

    DB::enableQueryLog();
    $this->get(($this->appPath)($past, $original))
        ->assertRedirect($voteWins
            ? MeetupPersonalLink::url($voting, $voter)
            : MeetupPersonalLink::url($attendance, $guest));

    // La consulta de votos pendientes debe formar parte de la búsqueda paginada.
    $queries = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn ($sql) => str_contains(strtolower($sql), 'tie_break_for_poll_id') && str_contains(strtolower($sql), 'coalesce'));
    expect($queries)->toHaveCount(1)
        ->and($queries->first())->toContain('meetup_invitations', 'limit');
})->with([
    'voto anterior' => ['2026-12-18', false, true],
    'desempate anterior' => ['2026-12-19', true, true],
    'asistencia anterior' => ['2026-12-21', false, false],
    'misma fecha y menor id de asistencia' => ['2026-12-20', true, false],
]);

it('uses the local day across batches for personal links and mobile resume', function ($zone, $localDay) {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 23:30', 'UTC'));
    [$past, $original] = ($this->makeMeetup)('2026-12-10', 'closed');
    foreach (range(1, 21) as $i) {
        [$expired] = ($this->makeMeetup)('2026-12-15', 'closed');
        $expired->update(['timezone' => 'Europe/Madrid']);
    }
    [$today, $guest] = ($this->makeMeetup)($localDay, 'closed');
    $today->update(['timezone' => $zone]);
    ($this->makeMeetup)('2026-12-17');

    $endpoint = 'https://example.test/ana';
    PushSubscription::create([
        'player_id' => $this->ana->id,
        'endpoint' => $endpoint,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'public_key' => 'test',
        'auth_token' => 'test',
    ]);

    $url = MeetupPersonalLink::url($today, $guest);
    $this->get(($this->appPath)($past, $original))->assertRedirect($url);
    $this->postJson(route('app.resume'), ['endpoint' => $endpoint])
        ->assertOk()->assertJsonPath('url', $url);
})->with([
    'Canarias' => ['Atlantic/Canary', '2026-12-15'],
    'Península' => ['Europe/Madrid', '2026-12-16'],
]);
