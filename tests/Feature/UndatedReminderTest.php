<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();
    $this->at = fn (string $time) => Carbon::setTestNow(Carbon::parse($time, 'Europe/Madrid'));
    ($this->at)('2026-12-05 12:00');

    $this->owner = User::factory()->create();
    $player = fn (string $name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name,
        'contact_email' => strtolower($name).'@example.com', 'is_active' => true,
    ]);
    $this->ana = $player('Ana');
    $this->bea = $player('Bea');

    // Sin plazo para confirmar: es lo que trae el formulario por defecto.
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-12',
        'first_game_time' => '17:00',
        'status' => 'open',
    ]);
    // Ana no ha respondido; Bea sí.
    $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    $this->meetup->invitations()->create(['player_id' => $this->bea->id, 'display_name' => 'Bea', 'first_game' => 'yes', 'responded_at' => now()]);

    $this->openPoll = function () {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Sábado · Primera partida',
            'token' => Str::upper(Str::random(10)),
            'status' => 'open',
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => 1,
        ]);
        $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
        $candidate = $poll->candidates()->create(['game_id' => $game->id]);
        $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
        $bea = $poll->participants()->create(['player_id' => $this->bea->id, 'display_name' => 'Bea']);
        $bea->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1]);

        return $poll;
    };
});

afterEach(fn () => Carbon::setTestNow());

function sentTo(string $email, ?string $line = null): bool
{
    $found = false;
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        function (MeetupPhaseChanged $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, $line, &$found) {
            $found = $found || ($notifiable->routes['mail'] === $email && ($line === null || $notification->lines === [$line]));

            return true;
        });

    return $found;
}

test('sin plazo, quien no ha respondido recibe un aviso dos días antes de la sesión', function () {
    ($this->at)('2026-12-10 16:55');
    $this->artisan('meetups:send-reminders');
    Notification::assertNothingSent();

    ($this->at)('2026-12-10 17:00');
    $this->artisan('meetups:send-reminders');
    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
    expect(sentTo('ana@example.com', 'La sesión es el sábado 12 y aún no has respondido. Así el organizador sabe para cuántos preparar.'))->toBeTrue();

    // Una sola vez.
    ($this->at)('2026-12-11 12:00');
    $this->artisan('meetups:send-reminders');
    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
});

test('con poco margen sale a mitad de camino y nunca de noche', function () {
    // Invitación el viernes a las 20:00 para el sábado a las 17:00: la mitad
    // cae a las 6:30 y se pasa a las 9:00.
    ($this->at)('2026-12-11 20:00');
    $this->meetup->forceFill(['opened_at' => now()])->save();

    ($this->at)('2026-12-12 08:59');
    $this->artisan('meetups:send-reminders');
    Notification::assertNothingSent();

    ($this->at)('2026-12-12 09:00');
    $this->artisan('meetups:send-reminders');
    expect(sentTo('ana@example.com', 'La sesión es hoy y aún no has respondido. Así el organizador sabe para cuántos preparar.'))->toBeTrue();
});

test('con plazo no sale el aviso sin plazo, sino el de siempre', function () {
    $this->meetup->update(['response_deadline_at' => Carbon::parse('2026-12-11 22:00', 'Europe/Madrid')->utc()]);

    ($this->at)('2026-12-10 17:00');
    $this->artisan('meetups:send-reminders');

    Notification::assertNothingSent();
});

test('sin plazo, quien no ha votado recibe un aviso un día después de abrir la votación', function () {
    ($this->at)('2026-12-06 11:00');
    $poll = ($this->openPoll)();

    ($this->at)('2026-12-07 10:55');
    $this->artisan('polls:process-deadlines');
    Notification::assertNothingSent();

    ($this->at)('2026-12-07 11:00');
    $this->artisan('polls:process-deadlines');
    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
    expect(sentTo('ana@example.com', 'Ordena los juegos que más te apetecen: tu voto cuenta para decidir a qué jugamos.'))->toBeTrue()
        ->and($poll->fresh()->voting_reminder_sent_at)->not->toBeNull();

    $this->artisan('polls:process-deadlines');
    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
});

test('el aviso de votar no sale de noche ni con la sesión ya empezada', function () {
    ($this->at)('2026-12-06 23:30');
    ($this->openPoll)();

    ($this->at)('2026-12-07 23:45');
    $this->artisan('polls:process-deadlines');
    Notification::assertNothingSent();

    ($this->at)('2026-12-08 09:00');
    $this->artisan('polls:process-deadlines');
    expect(sentTo('ana@example.com'))->toBeTrue();
});

test('abierta el mismo día de la sesión, el aviso de votar sale a mitad de camino', function () {
    ($this->at)('2026-12-12 10:00');
    ($this->openPoll)();

    ($this->at)('2026-12-12 13:25');
    $this->artisan('polls:process-deadlines');
    Notification::assertNothingSent();

    ($this->at)('2026-12-12 13:30');
    $this->artisan('polls:process-deadlines');
    expect(sentTo('ana@example.com'))->toBeTrue();
});

test('reabrir la votación vuelve a contar desde cero', function () {
    ($this->at)('2026-12-06 11:00');
    $poll = ($this->openPoll)();
    $poll->forceFill(['voting_reminder_sent_at' => now()])->save();

    ($this->at)('2026-12-08 12:00');
    $poll->update(['status' => 'draft']);
    $poll->update(['status' => 'open']);

    expect($poll->fresh()->voting_reminder_sent_at)->toBeNull()
        ->and($poll->fresh()->opened_at->equalTo(now()))->toBeTrue();
});
