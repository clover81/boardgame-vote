<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Support\GuestNoticeRelevance;
use App\Support\MeetupCalendar;
use App\Support\MeetupPersonalLink;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-12 09:05:00', 'Europe/Madrid'));

    $this->owner = User::factory()->create();
    $player = fn (string $name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name,
        'contact_email' => strtolower($name).'@example.com', 'is_active' => true,
    ]);
    $this->ana = $player('Ana');
    $this->bea = $player('Bea');
    $this->carlos = $player('Carlos');

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-12',
        'status' => 'open',
        'first_game_time' => '17:00',
        'has_second_game' => true,
        'second_game_time' => '19:30',
    ]);

    // Ana viene a las dos; Bea solo a la segunda; Carlos no viene.
    $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana', 'first_game' => 'yes', 'second_game' => 'yes', 'responded_at' => now()]);
    $this->meetup->invitations()->create(['player_id' => $this->bea->id, 'display_name' => 'Bea', 'first_game' => 'no', 'second_game' => 'yes', 'responded_at' => now()]);
    $this->meetup->invitations()->create(['player_id' => $this->carlos->id, 'display_name' => 'Carlos', 'first_game' => 'no', 'second_game' => 'no', 'responded_at' => now()]);

    $this->poll = function (int $slot, string $status, array $players) {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Sábado · '.$slot,
            'token' => Str::upper(Str::random(10)),
            'status' => $status,
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => $slot,
        ]);
        $game = Game::create(['name' => $slot === 1 ? 'Azul' : 'Catan', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
        $candidate = $poll->candidates()->create(['game_id' => $game->id]);
        foreach ($players as $player) {
            $participant = $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
            if ($status === 'closed') {
                $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1]);
            }
        }

        return $poll;
    };
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, list<string>> */
function dayReminderLines(): array
{
    $lines = [];
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        function (MeetupPhaseChanged $notification, array $channels, AnonymousNotifiable $notifiable) use (&$lines) {
            $lines[$notifiable->routes['mail']] = $notification->lines;

            return true;
        });

    return $lines;
}

test('el día de la sesión, a las 9:00, avisa a quien viene con la hora y el juego elegido', function () {
    ($this->poll)(1, 'closed', [$this->ana]);
    ($this->poll)(2, 'open', [$this->ana, $this->bea]);

    $this->artisan('meetups:send-reminders')->assertSuccessful();

    Notification::assertSentTimes(MeetupPhaseChanged::class, 2);
    expect(dayReminderLines())->toBe([
        'ana@example.com' => [
            'Primera partida a las 17:00: Azul.',
            'Segunda partida a las 19:30.',
            'Aún te falta votar: hazlo antes de que se cierre la votación.',
        ],
        'bea@example.com' => [
            'Segunda partida a las 19:30.',
            'Aún te falta votar: hazlo antes de que se cierre la votación.',
        ],
    ]);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->subject === 'Clover · Hoy: Sábado de juegos'
            && $notification->heading === '¡Hoy es la sesión!');

    // Una sola vez por día.
    $this->artisan('meetups:send-reminders');
    Notification::assertSentTimes(MeetupPhaseChanged::class, 2);
    expect($this->meetup->fresh()->day_reminder_sent_at)->not->toBeNull();
});

test('el aviso del día sale solo en su ventana', function (string $now, bool $sent) {
    Carbon::setTestNow(Carbon::parse($now, 'Europe/Madrid'));

    $this->artisan('meetups:send-reminders');

    Notification::assertSentTimes(MeetupPhaseChanged::class, $sent ? 2 : 0);
})->with([
    'la víspera' => ['2026-12-11 20:00', false],
    'antes de las 9:00' => ['2026-12-12 08:55', false],
    'por la tarde, antes de la última partida' => ['2026-12-12 18:00', true],
    'ya empezada la última' => ['2026-12-12 19:45', false],
]);

test('con una partida temprana sale dos horas antes', function () {
    $this->meetup->update(['first_game_time' => '10:00', 'has_second_game' => false]);
    Carbon::setTestNow(Carbon::parse('2026-12-12 08:00', 'Europe/Madrid'));

    $this->artisan('meetups:send-reminders');

    expect(dayReminderLines())->toBe(['ana@example.com' => ['Partida a las 10:00.']]);
});

test('una sesión cancelada o en borrador no avisa, y cambiar el día permite avisar de nuevo', function () {
    $this->meetup->update(['status' => 'cancelled']);
    $this->artisan('meetups:send-reminders');
    Notification::assertNothingSent();

    $this->meetup->update(['status' => 'open', 'day_reminder_sent_at' => now()]);
    $this->meetup->update(['starts_on' => '2026-12-13']);
    expect($this->meetup->fresh()->day_reminder_sent_at)->toBeNull();
});

test('el aviso encolado deja de tener sentido si ya no viene o no es ese día', function () {
    $guest = $this->meetup->invitations()->where('player_id', $this->ana->id)->sole();
    $context = ['kind' => 'day_reminder', 'invitation' => $guest->id];
    $url = MeetupPersonalLink::url($this->meetup, $guest);

    expect(GuestNoticeRelevance::stillRelevant($context, $this->ana->id, $url))->toBeTrue();

    $guest->update(['first_game' => 'no', 'second_game' => 'no']);
    expect(GuestNoticeRelevance::stillRelevant($context, $this->ana->id, $url))->toBeFalse();

    $guest->update(['first_game' => 'yes']);
    Carbon::setTestNow(Carbon::parse('2026-12-13 09:00', 'Europe/Madrid'));
    expect(GuestNoticeRelevance::stillRelevant($context, $this->ana->id, $url))->toBeFalse();
});

test('el calendario lleva una alarma dos horas antes', function () {
    expect(MeetupCalendar::ics($this->meetup))->toContain("BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:Sábado de juegos\r\nTRIGGER:-PT2H\r\nEND:VALARM");

    $this->meetup->update(['first_game_time' => null, 'has_second_game' => false]);
    expect(MeetupCalendar::ics($this->meetup->fresh()))->toContain('TRIGGER:PT9H');
});
