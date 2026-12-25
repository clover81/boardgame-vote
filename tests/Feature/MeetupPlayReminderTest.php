<?php

use App\Jobs\SendAccountPush;
use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MeetupPlayPending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    config(['mail.guest_notifications' => true, 'mail.meetup_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();
    Queue::fake();
    $this->at = fn (string $time) => Carbon::setTestNow(Carbon::parse($time, 'Europe/Madrid'));
    ($this->at)('2026-12-12 12:00');

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-12',
        'first_game_time' => '17:00',
        'status' => 'closed',
    ]);
    $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana', 'first_game' => 'yes', 'responded_at' => now()]);

    $this->closedPoll = function (int $slot, string $gameName, bool $tied = false) {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Sábado · '.$slot,
            'token' => Str::upper(Str::random(10)),
            'status' => 'closed',
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => $slot,
        ]);
        $game = Game::create(['name' => $gameName, 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
        $candidate = $poll->candidates()->create(['game_id' => $game->id]);
        $ana = $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
        $ana->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1]);

        if ($tied) {
            $other = Game::create(['name' => 'Otro', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
            $second = $poll->candidates()->create(['game_id' => $other->id]);
            $bea = Player::create(['created_by' => $this->owner->id, 'name' => 'Bea', 'is_active' => true]);
            $beaParticipant = $poll->participants()->create(['player_id' => $bea->id, 'display_name' => 'Bea']);
            $beaParticipant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $second->id, 'position' => 1]);
        }

        return $poll;
    };
});

afterEach(fn () => Carbon::setTestNow());

function playPendingMail(): ?MeetupPlayPending
{
    $sent = null;
    Notification::assertSentTo(test()->owner, MeetupPlayPending::class, function (MeetupPlayPending $notification) use (&$sent) {
        $sent = $notification;

        return true;
    });

    return $sent;
}

test('el día después, a las 10:00, recuerda al organizador registrar la partida y lleva a su registro', function () {
    $poll = ($this->closedPoll)(1, 'Azul');

    ($this->at)('2026-12-13 09:55');
    $this->artisan('meetups:send-reminders');
    Notification::assertNothingSent();

    ($this->at)('2026-12-13 10:00');
    $this->artisan('meetups:send-reminders');

    $mail = playPendingMail()->toMail($this->owner);
    expect($mail->subject)->toBe('Clover · Falta registrar Sábado de juegos')
        ->and($mail->viewData['heading'])->toBe('¿Cómo fue Sábado de juegos?')
        ->and($mail->viewData['lines'][0])->toBe('Falta registrar la partida (Azul).')
        ->and($mail->viewData['actionUrl'])->toBe(route('plays.create-from-poll', $poll->id))
        ->and($this->meetup->fresh()->play_reminder_sent_at)->not->toBeNull();

    // Una sola vez.
    ($this->at)('2026-12-13 12:00');
    $this->artisan('meetups:send-reminders');
    Notification::assertSentTimes(MeetupPlayPending::class, 1);
});

test('con dos partidas pendientes las nombra y lleva a la sesión', function () {
    $this->meetup->update(['has_second_game' => true, 'second_game_time' => '19:30']);
    ($this->closedPoll)(1, 'Azul');
    ($this->closedPoll)(2, 'Catan', tied: true);

    ($this->at)('2026-12-13 10:00');
    $this->artisan('meetups:send-reminders');

    $mail = playPendingMail()->toMail($this->owner);
    expect($mail->viewData['lines'][0])->toBe('Falta registrar la Primera partida (Azul) y la Segunda partida (empate por resolver).')
        ->and($mail->viewData['actionUrl'])->toBe(route('meetups.show', $this->meetup->id));
});

test('no avisa si ya se registró, ni con la sesión cancelada, ni pasados unos días', function (string $case) {
    $poll = ($this->closedPoll)(1, 'Azul');

    match ($case) {
        'registrada' => Play::create(['created_by' => $this->owner->id, 'game_id' => $poll->candidates()->value('game_id'), 'poll_id' => $poll->id, 'played_at' => '2026-12-12']),
        'cancelada' => $this->meetup->update(['status' => 'cancelled']),
        'antigua' => null,
    };

    ($this->at)($case === 'antigua' ? '2026-12-16 10:00' : '2026-12-13 10:00');
    $this->artisan('meetups:send-reminders');

    Notification::assertNothingSent();
    Queue::assertNothingPushed();
})->with(['registrada', 'cancelada', 'antigua']);

test('si la registra antes de que salga el correo de respaldo, no llega', function () {
    $poll = ($this->closedPoll)(1, 'Azul');
    ($this->at)('2026-12-13 10:00');
    $this->artisan('meetups:send-reminders');

    Play::create(['created_by' => $this->owner->id, 'game_id' => $poll->candidates()->value('game_id'), 'poll_id' => $poll->id, 'played_at' => '2026-12-12']);

    expect(playPendingMail()->shouldSend($this->owner, 'mail'))->toBeFalse();
});

test('con notificaciones en el móvil le llega ahí, con el correo de respaldo', function () {
    $keys = VAPID::createVapidKeys();
    config([
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
        'services.webpush.subject' => 'https://example.com',
    ]);
    PushSubscription::create([
        'user_id' => $this->owner->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/owner',
        'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/owner'),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
    $poll = ($this->closedPoll)(1, 'Azul');

    ($this->at)('2026-12-13 10:00');
    $this->artisan('meetups:send-reminders');

    Notification::assertNothingSent();
    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->userId === $this->owner->id
        && $job->payload['title'] === '¿Cómo fue Sábado de juegos?'
        && $job->payload['body'] === 'Falta registrar la partida (Azul).'
        && $job->payload['url'] === route('plays.create-from-poll', $poll->id)
        && $job->payload['tag'] === 'meetup-play-'.$this->meetup->id);
});

test('cambiar el día de la sesión vuelve a permitir el aviso', function () {
    $this->meetup->forceFill(['play_reminder_sent_at' => now()])->save();
    $this->meetup->update(['starts_on' => '2026-12-19']);

    expect($this->meetup->fresh()->play_reminder_sent_at)->toBeNull();
});
