<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Services\MeetupGuestNotifier;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Europe/Madrid'));

    $this->owner = User::factory()->create();

    $player = fn (string $name, ?string $email) => Player::create([
        'created_by' => $this->owner->id,
        'name' => $name,
        'contact_email' => $email,
        'is_active' => true,
    ]);

    $this->ana = $player('Ana', 'ana@example.com');
    $this->miki = $player('Miki', 'miki@example.com');
    $this->dani = $player('Dani', null);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-12',
        'status' => 'open',
        'response_deadline_at' => Carbon::parse('2026-12-10 13:30:00', 'Europe/Madrid')->utc(),
    ]);

    // Ana no ha respondido; Miki sí; Dani no tiene correo.
    $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    $this->meetup->invitations()->create(['player_id' => $this->miki->id, 'display_name' => 'Miki', 'first_game' => 'yes', 'responded_at' => now()]);
    $this->meetup->invitations()->create(['player_id' => $this->dani->id, 'display_name' => 'Dani']);
});

afterEach(fn () => Carbon::setTestNow());

test('pending guests are reminded four hours before the deadline', function () {
    $this->artisan('meetups:send-reminders')->assertSuccessful();

    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ana@example.com'
            && $notification->lines === ['El plazo para confirmar acaba hoy a las 13:30 y aún no has respondido.']
            && str_contains($notification->actionUrl, 'fase=asistencia'));

    expect($this->meetup->fresh()->attendance_reminder_sent_at)->not->toBeNull();
});

test('the reminder is sent only once per deadline', function () {
    $this->artisan('meetups:send-reminders');
    $this->artisan('meetups:send-reminders');

    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
});

test('nothing is sent while the deadline is more than four hours away', function () {
    $this->meetup->update(['response_deadline_at' => Carbon::parse('2026-12-10 14:30:00', 'Europe/Madrid')->utc()]);

    $this->artisan('meetups:send-reminders');

    Notification::assertNothingSent();
    expect($this->meetup->fresh()->attendance_reminder_sent_at)->toBeNull();
});

test('closed, cancelled or expired meetups are not reminded', function (array $attributes) {
    $this->meetup->update($attributes);

    $this->artisan('meetups:send-reminders');

    Notification::assertNothingSent();
})->with([
    'closed' => [['status' => 'closed']],
    'cancelled' => [['status' => 'cancelled']],
    'expired' => [['response_deadline_at' => '2026-12-10 07:00:00']],
]);

test('moving the deadline allows a new reminder', function () {
    $this->artisan('meetups:send-reminders');

    $this->meetup->update(['response_deadline_at' => Carbon::parse('2026-12-11 20:00:00', 'Europe/Madrid')->utc()]);
    expect($this->meetup->fresh()->attendance_reminder_sent_at)->toBeNull();

    Carbon::setTestNow(Carbon::parse('2026-12-11 17:00:00', 'Europe/Madrid'));
    $this->artisan('meetups:send-reminders');

    Notification::assertSentTimes(MeetupPhaseChanged::class, 2);
});

test('the deadline is described in words', function (string $now, string $deadline, string $expected) {
    Carbon::setTestNow(Carbon::parse($now, 'Europe/Madrid'));
    $this->meetup->response_deadline_at = Carbon::parse($deadline, 'Europe/Madrid')->utc();

    expect(MeetupGuestNotifier::deadlineLabel($this->meetup))->toBe($expected);
})->with([
    'today' => ['2026-12-10 10:00', '2026-12-10 21:00', 'hoy a las 21:00'],
    'tomorrow' => ['2026-12-10 22:00', '2026-12-11 0:30', 'mañana a las 0:30'],
    'later' => ['2026-12-08 10:00', '2026-12-11 9:00', 'el viernes 11 a las 9:00'],
]);

test('the organizer panel tells whether the reminder is pending or sent', function () {
    $this->withoutVite();

    $props = fn () => $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertOk()->viewData('page')['props']['meetup'];

    expect($props())->toMatchArray(['guest_notifications_available' => true, 'attendance_reminder_sent' => false]);

    $this->artisan('meetups:send-reminders');

    expect($props()['attendance_reminder_sent'])->toBeTrue();
});

test('a deadline moved after the first lookup is not reminded early', function () {
    // Entre la consulta inicial y el bloqueo, el organizador amplía el plazo.
    $moved = false;
    DB::listen(function (QueryExecuted $query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'attendance_reminder_sent_at')) {
            $moved = true;
            DB::table('meetups')->where('id', $this->meetup->id)
                ->update(['response_deadline_at' => Carbon::parse('2026-12-12 20:00:00', 'Europe/Madrid')->utc()]);
        }
    });

    $this->artisan('meetups:send-reminders')->expectsOutputToContain('Quedadas recordadas: 0');

    expect($moved)->toBeTrue()
        ->and($this->meetup->fresh()->attendance_reminder_sent_at)->toBeNull();
    Notification::assertNothingSent();
});
