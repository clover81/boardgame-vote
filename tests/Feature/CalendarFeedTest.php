<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Support\CalendarFeed;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now('Europe/Madrid')->setTime(12, 0));
    $this->owner = User::factory()->create();
});

function calendarMeetup(int $ownerId, string $name, array $attributes = []): Meetup
{
    return Meetup::create([
        'created_by' => $ownerId,
        'name' => $name,
        'starts_on' => now('Europe/Madrid')->addWeek()->toDateString(),
        'first_game_time' => '17:00',
        'status' => 'open',
        ...$attributes,
    ]);
}

function feedFor(User $user): string
{
    CalendarFeed::rotate($user);

    return test()->get(CalendarFeed::url($user->refresh()))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
        ->getContent();
}

test('crear, cambiar y desactivar el enlace desde Ajustes', function () {
    $this->actingAs($this->owner)->get('/settings/calendario')
        ->assertInertia(fn (Assert $page) => $page->component('settings/Calendar')->where('feedUrl', null));

    $this->post('/settings/calendario')->assertRedirect('/settings/calendario')->assertSessionHas('success');
    $first = CalendarFeed::url($this->owner->refresh());
    expect($first)->toStartWith(url('/calendario/'))->toEndWith('.ics');

    // El enlace se guarda cifrado; en la base solo queda la huella legible.
    $row = DB::table('users')->find($this->owner->id);
    expect($row->calendar_token)->not->toContain(basename($first, '.ics'))
        ->and($row->calendar_token_hash)->toBe(hash('sha256', basename($first, '.ics')));

    $this->get('/settings/calendario')
        ->assertInertia(fn (Assert $page) => $page->where('feedUrl', $first));

    $this->post('/settings/calendario')->assertSessionHas('success');
    $second = CalendarFeed::url($this->owner->refresh());
    expect($second)->not->toBe($first);
    $this->get($first)->assertNotFound();
    $this->get($second)->assertOk();

    $this->delete('/settings/calendario')->assertRedirect('/settings/calendario');
    expect(CalendarFeed::url($this->owner->refresh()))->toBeNull();
    $this->get($second)->assertNotFound();
});

test('el enlace no se comparte con la interfaz ni se puede adivinar', function () {
    CalendarFeed::rotate($this->owner);

    expect($this->owner->refresh()->toArray())->not->toHaveKeys(['calendar_token', 'calendar_token_hash']);
    $this->get('/calendario/'.str_repeat('a', 40).'.ics')->assertNotFound();
    $this->get('/calendario/corto.ics')->assertNotFound();
});

test('lleva las sesiones que organizo, sin borradores, canceladas ni antiguas', function () {
    calendarMeetup($this->owner->id, 'Sábado de juegos', ['description' => 'Trae, picoteo; gracias']);
    calendarMeetup($this->owner->id, 'Cerrada', ['status' => 'closed', 'first_game_time' => null]);
    calendarMeetup($this->owner->id, 'Borrador', ['status' => 'draft']);
    calendarMeetup($this->owner->id, 'Cancelada', ['status' => 'cancelled']);
    calendarMeetup($this->owner->id, 'Muy antigua', ['starts_on' => now()->subDays(200)->toDateString()]);
    calendarMeetup(User::factory()->create()->id, 'De otra cuenta');

    $ics = feedFor($this->owner);

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->toContain("X-WR-CALNAME:Clover · Sesiones de juegos\r\n")
        ->toContain('REFRESH-INTERVAL;VALUE=DURATION:PT1H')
        ->toContain('SUMMARY:Sábado de juegos')
        ->toContain('Trae\\, picoteo\\; gracias')
        ->toContain('SUMMARY:Cerrada')
        // Sin hora: evento de día completo.
        ->toContain('DTSTART;VALUE=DATE:')
        ->toContain('URL:'.url('/meetups/'))
        ->not->toContain('Borrador')
        ->not->toContain('Cancelada')
        ->not->toContain('Muy antigua')
        ->not->toContain('De otra cuenta')
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(2);

    // Al cancelarla, desaparece en la siguiente actualización.
    Meetup::query()->where('name', 'Sábado de juegos')->update(['status' => 'cancelled']);
    expect($this->get(CalendarFeed::url($this->owner))->getContent())->not->toContain('Sábado de juegos');
});

test('un amigo con cuenta recibe las sesiones a las que le invitan, salvo las que rechaza', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);

    $invited = calendarMeetup($this->owner->id, 'Te esperamos');
    $invited->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana']);

    $maybe = calendarMeetup($this->owner->id, 'Quizá voy', ['has_dinner' => true, 'dinner_time' => '21:00']);
    $maybe->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana'])
        ->forceFill(['first_game' => 'no', 'dinner' => 'maybe', 'responded_at' => now()])->save();

    $declined = calendarMeetup($this->owner->id, 'No puedo');
    $declined->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana'])
        ->forceFill(['first_game' => 'no', 'responded_at' => now()])->save();

    calendarMeetup($this->owner->id, 'Sin invitarla');

    $ics = feedFor($friend);

    expect($ics)->toContain('SUMMARY:Te esperamos')
        ->toContain('SUMMARY:Quizá voy')
        ->toContain('URL:'.url('/group/activity/'.$invited->id.'/invitation'))
        ->not->toContain('No puedo')
        ->not->toContain('Sin invitarla');
});
