<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Services\MeetupGuestNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();

    $this->owner = User::factory()->create();

    $player = fn (string $name, array $attributes = []) => Player::create([
        'created_by' => $this->owner->id,
        'name' => $name,
        'is_active' => true,
        ...$attributes,
    ]);

    $this->ana = $player('Ana', ['contact_email' => 'ana@example.com']);
    $this->miki = $player('Miki', ['contact_phone' => '+34600111222']);
    $this->dani = $player('Dani', ['contact_email' => 'dani@example.com', 'email_unsubscribed_at' => now()]);
    $this->me = $player('Yo', ['contact_email' => 'yo@example.com']);
    $this->owner->forceFill(['profile_player_id' => $this->me->id])->save();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'draft',
    ]);

    foreach ([$this->ana, $this->miki, $this->dani, $this->me] as $guest) {
        $this->meetup->invitations()->create(['player_id' => $guest->id, 'display_name' => $guest->name]);
    }

    $this->games = collect(['Azul', 'Cascadia'])->map(fn ($name) => Game::create([
        'name' => $name,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]));
});

/** @return list<string> */
function notifiedEmails(): array
{
    $emails = [];
    Notification::assertSentTo(
        new AnonymousNotifiable,
        MeetupPhaseChanged::class,
        function (MeetupPhaseChanged $notification, array $channels, AnonymousNotifiable $notifiable) use (&$emails) {
            $emails[] = $notifiable->routes['mail'];

            return true;
        }
    );

    sort($emails);

    return $emails;
}

function guestPoll(Meetup $meetup, array $players, array $games, string $status = 'draft'): Poll
{
    $poll = Poll::create([
        'created_by' => $meetup->created_by,
        'name' => $meetup->name.' · Juego 1',
        'token' => Str::upper(Str::random(10)),
        'status' => $status,
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $meetup->id,
        'meetup_slot' => 1,
    ]);

    foreach ($players as $player) {
        $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
    }

    foreach ($games as $game) {
        $poll->candidates()->create(['game_id' => $game->id]);
    }

    return $poll;
}

test('opening a meetup emails guests with an address, never the organizer or unsubscribed guests', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    expect(notifiedEmails())->toBe(['ana@example.com']);

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class, function (MeetupPhaseChanged $notification) {
        $mail = $notification->toMail(new AnonymousNotifiable);

        return $notification->heading === '¿Te apuntas a Sábado de juegos?'
            && str_contains($notification->actionUrl, '/invitation/'.$this->meetup->fresh()->public_token)
            && str_contains($notification->unsubscribeUrl, '/avisos/baja/'.$this->ana->id)
            && $mail->subject === 'Clover · Te invitan a Sábado de juegos';
    });
});

test('the invitation email carries the meetup as a calendar event', function () {
    $this->meetup->update(['first_game_time' => '17:00', 'has_dinner' => true, 'dinner_time' => '21:00']);

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class, function (MeetupPhaseChanged $notification) {
        $mail = $notification->toMail(new AnonymousNotifiable);
        $attachment = $mail->rawAttachments[0] ?? null;
        $html = (string) $mail->render();

        return $attachment !== null
            && $attachment['name'] === 'clover-quedada-'.$this->meetup->id.'.ics'
            && str_starts_with($attachment['options']['mime'], 'text/calendar')
            && str_contains($attachment['data'], 'SUMMARY:Sábado de juegos')
            && str_contains($attachment['data'], 'METHOD:PUBLISH')
            && str_contains(str_replace("\r\n ", '', $attachment['data']), '/voy/')
            && str_contains($html, 'Guárdala en tu calendario')
            && str_contains($html, 'calendar.google.com');
    });
});

test('the calendar event uses the meetup as it is when the email goes out', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    $this->meetup->update(['first_game_time' => '18:30']);

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class, function (MeetupPhaseChanged $notification) {
        $data = $notification->toMail(new AnonymousNotifiable)->rawAttachments[0]['data'];
        $start = CarbonImmutable::parse($this->meetup->starts_on->toDateString().' 18:30', 'Europe/Madrid')->utc();

        return str_contains($data, 'DTSTART:'.$start->format('Ymd\THis\Z'));
    });
});

test('other phase emails and cancelled meetups carry no calendar event', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $this->meetup->update(['status' => 'cancelled']);

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class, function (MeetupPhaseChanged $notification) {
        $mail = $notification->toMail(new AnonymousNotifiable);

        return $mail->rawAttachments === [] && ! str_contains((string) $mail->render(), 'Guárdala en tu calendario');
    });

    Notification::fake();
    app(MeetupGuestNotifier::class)->meetupCancelled($this->meetup->fresh());

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->calendarInvitationId === null);
});

test('reopening confirmations does not invite again', function () {
    $this->meetup->update(['status' => 'closed']);

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    Notification::assertNothingSent();
});

test('nothing is sent when guest notifications are switched off', function () {
    config(['mail.guest_notifications' => false]);

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    Notification::assertNothingSent();
});

test('cancelling a published meetup tells the guests', function () {
    $this->meetup->update(['status' => 'open']);

    $this->actingAs($this->owner)->patch(route('meetups.cancel', $this->meetup))->assertRedirect();

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->heading === 'Sábado de juegos queda cancelada');
});

test('opening the vote emails the poll participants with their voting link', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all());

    $this->actingAs($this->owner)->patch(route('polls.open', $poll))->assertRedirect();

    expect(notifiedEmails())->toBe(['ana@example.com']);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => str_contains($notification->actionUrl, 'fase=votacion'));
});

test('a guest who is not in the poll does not get the voting email', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->miki, $this->me], $this->games->all());

    $this->actingAs($this->owner)->patch(route('polls.open', $poll))->assertRedirect();

    Notification::assertNothingSent();
});

test('closing the vote announces the winning game', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'open');
    $participant = $poll->participants()->where('player_id', $this->ana->id)->first();
    $participant->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $poll->candidates()->where('game_id', $this->games[1]->id)->value('id'),
        'position' => 1,
    ]);

    $this->actingAs($this->owner)->patch(route('polls.close', $poll))->assertRedirect();

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        function (MeetupPhaseChanged $notification) {
            $mail = $notification->toMail(new AnonymousNotifiable);
            $text = $mail->subject.' '.$notification->heading.' '.implode(' ', $notification->lines).' '.$mail->render();

            // El ganador se descubre en la web, no en el correo.
            return $notification->actionLabel === 'Descubrir el ganador'
                && ! str_contains($text, 'Cascadia')
                && str_contains($notification->actionUrl, 'fase=resultado');
        });
});

test('registering the play tells the invited players who won', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'closed');
    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Mi colección'])
        ->games()->attach($this->games->pluck('id')->all());

    $this->actingAs($this->owner)->post(route('plays.store'), [
        'poll_id' => $poll->id,
        'game_ids' => [$this->games[0]->id],
        'player_ids' => [$this->ana->id, $this->miki->id],
        'winner_player_ids' => [$this->games[0]->id => [$this->miki->id]],
        'played_at' => $this->meetup->starts_on->toDateString(),
    ])->assertSessionHasNoErrors();

    expect(notifiedEmails())->toBe(['ana@example.com']);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->lines === ['Azul: ganó Miki.']
            && str_contains($notification->actionUrl, 'fase=partida'));

    $notice = queuedNoticeFor($this->ana);
    expect(stillSends($notice))->toBeTrue();
    $play = Play::sole();
    $play->update(['notes' => 'Solo cambia una nota privada']);
    expect(stillSends($notice))->toBeTrue();
    $play->players()->updateExistingPivot($this->miki->id, ['is_winner' => false]);
    expect(stillSends($notice))->toBeFalse();
});

test('a queued email is dropped if the address changed or the guest unsubscribed meanwhile', function () {
    $notification = new MeetupPhaseChanged(
        playerId: $this->ana->id,
        email: 'ana@example.com',
        subject: 's', eyebrow: 'e', heading: 'h', meetupLine: 'm', lines: [],
        actionLabel: 'a', actionUrl: 'https://example.com', unsubscribeUrl: 'https://example.com',
    );
    $notifiable = (new AnonymousNotifiable)->route('mail', 'ana@example.com');

    expect($notification->shouldSend($notifiable, 'mail'))->toBeTrue();

    $this->ana->update(['email_unsubscribed_at' => now()]);
    expect($notification->shouldSend($notifiable, 'mail'))->toBeFalse();

    $this->ana->update(['email_unsubscribed_at' => null, 'contact_email' => 'nueva@example.com']);
    expect($notification->shouldSend($notifiable, 'mail'))->toBeFalse();
});

test('the unsubscribe link asks for confirmation before unsubscribing', function () {
    $url = MeetupGuestNotifier::unsubscribeUrl($this->ana->id, 'ana@example.com');

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('notifications/unsubscribe')
        ->where('status', 'subscribed')
        ->where('playerName', 'Ana'));

    expect($this->ana->fresh()->email_unsubscribed_at)->toBeNull();

    $this->post($url)->assertRedirect($url);

    expect($this->ana->fresh()->email_unsubscribed_at)->not->toBeNull();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('status', 'unsubscribed'));
});

test('an unsubscribe link for an old address does nothing', function () {
    $url = MeetupGuestNotifier::unsubscribeUrl($this->ana->id, 'antigua@example.com');

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('status', 'stale'));
    $this->post($url)->assertRedirect();

    expect($this->ana->fresh()->email_unsubscribed_at)->toBeNull();
});

test('unsubscribe links must be signed', function () {
    $this->get('/avisos/baja/'.$this->ana->id.'?email=x')->assertForbidden();
    $this->post('/avisos/baja/'.$this->ana->id.'?email=x')->assertForbidden();
});

test('the organizer sees which guests get emails and their whatsapp number', function () {
    $this->meetup->update(['status' => 'open']);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations', fn ($invitations) => collect($invitations)->keyBy('display_name')->map(
                fn ($guest) => [$guest['email_alerts'], $guest['whatsapp_phone']]
            )->all() === [
                'Ana' => [true, null],
                'Dani' => [false, null],
                'Miki' => [false, '34600111222'],
                'Yo' => [true, null],
            ]));
});

test('dos jugadores con el mismo correo reciben cada uno su aviso con su enlace', function () {
    // Miki comparte el correo de la familia con Ana, pero solo él vota.
    $this->miki->update(['contact_email' => 'ana@example.com']);
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->miki, $this->me], $this->games->all());

    $this->actingAs($this->owner)->patch(route('polls.open', $poll))->assertSessionHasNoErrors();

    expect(notifiedEmails())->toBe(['ana@example.com']);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->playerId === $this->miki->id
            && $notification->email === 'ana@example.com');
});

test('al abrir la quedada, cada jugador de un correo compartido recibe su invitación', function () {
    $this->miki->update(['contact_email' => 'ana@example.com']);

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    $players = [];
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        function (MeetupPhaseChanged $notification) use (&$players) {
            $players[] = $notification->playerId;

            return true;
        });
    sort($players);
    expect($players)->toBe([$this->ana->id, $this->miki->id]);
});

test('los invitados añadidos con la quedada abierta reciben la invitación, solo ellos', function (string $status, bool $sent) {
    $this->meetup->update(['status' => $status]);
    $leo = Player::create(['created_by' => $this->owner->id, 'name' => 'Leo', 'is_active' => true, 'contact_email' => 'leo@example.com']);
    $meetup = $this->meetup->fresh();

    $this->actingAs($this->owner)->patch(route('meetups.update', $meetup), [
        'name' => $meetup->name,
        'starts_on' => $meetup->starts_on->toDateString(),
        'first_game_time' => null,
        'has_second_game' => false,
        'has_dinner' => false,
        'notify_by_email' => true,
        'submission_key' => (string) Str::uuid(),
        'player_ids' => [$this->ana->id, $this->miki->id, $this->dani->id, $this->me->id, $leo->id],
    ])->assertSessionHasNoErrors();

    if ($sent) {
        expect(notifiedEmails())->toBe(['leo@example.com']);
        Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
            fn (MeetupPhaseChanged $notification) => $notification->heading === '¿Te apuntas a Sábado de juegos?');
    } else {
        Notification::assertNothingSent();
    }
})->with([
    'abierta' => ['open', true],
    'en borrador' => ['draft', false],
    'con las confirmaciones cerradas' => ['closed', false],
]);

/** El aviso que se encoló para Ana, para comprobarlo «al salir de la cola». */
function queuedNoticeFor(Player $player): MeetupPhaseChanged
{
    $sent = Notification::sent(new AnonymousNotifiable, MeetupPhaseChanged::class)
        ->filter(fn (MeetupPhaseChanged $notification) => $notification->playerId === $player->id);

    expect($sent)->toHaveCount(1);

    return $sent->first();
}

function stillSends(MeetupPhaseChanged $notification): bool
{
    return $notification->shouldSend((new AnonymousNotifiable)->route('mail', $notification->email), 'mail');
}

test('una invitación en cola no sale si la quedada se cancela o el invitado se retira', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $invitation = queuedNoticeFor($this->ana);

    expect(stillSends($invitation))->toBeTrue();

    $this->meetup->update(['status' => 'cancelled']);
    expect(stillSends($invitation))->toBeFalse();

    $this->meetup->update(['status' => 'open']);
    $this->meetup->invitations()->where('player_id', $this->ana->id)->delete();
    expect(stillSends($invitation))->toBeFalse();
});

test('el aviso de cancelación sale aunque la quedada ya esté cancelada', function () {
    $this->meetup->update(['status' => 'open']);
    $this->actingAs($this->owner)->patch(route('meetups.cancel', $this->meetup))->assertRedirect();

    expect(stillSends(queuedNoticeFor($this->ana)))->toBeTrue();
});

test('el recordatorio de asistencia en cola no sale si el invitado ya respondió', function () {
    $this->meetup->update(['status' => 'open', 'response_deadline_at' => now()->addHour()]);
    app(MeetupGuestNotifier::class)->attendanceReminder($this->meetup->fresh());
    $reminder = queuedNoticeFor($this->ana);

    expect(stillSends($reminder))->toBeTrue();

    $this->meetup->invitations()->where('player_id', $this->ana->id)->update(['responded_at' => now()]);
    expect(stillSends($reminder))->toBeFalse();
});

test('un aviso de votación en cola no sale si la votación ya se cerró', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all());
    $this->actingAs($this->owner)->patch(route('polls.open', $poll))->assertRedirect();
    $notice = queuedNoticeFor($this->ana);

    expect(stillSends($notice))->toBeTrue();

    $poll->update(['status' => 'closed']);
    expect(stillSends($notice))->toBeFalse();
});

test('el recordatorio de votar en cola no sale si el jugador ya votó', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'open');
    $poll->update(['voting_deadline_at' => now()->addHour()]);
    app(MeetupGuestNotifier::class)->votingReminder($poll->fresh());
    $reminder = queuedNoticeFor($this->ana);

    expect(stillSends($reminder))->toBeTrue();

    $participant = $poll->participants()->where('player_id', $this->ana->id)->first();
    $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $poll->candidates()->first()->id, 'position' => 1]);
    expect(stillSends($reminder))->toBeFalse();
});

test('el texto del correo lleva la fecha vigente al enviarse, igual que el calendario', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $invitation = queuedNoticeFor($this->ana);

    $newDate = now('Europe/Madrid')->addDays(10);
    $this->meetup->update(['starts_on' => $newDate->toDateString()]);

    $html = (string) $invitation->toMail(new AnonymousNotifiable)->render();
    $expected = ucfirst($newDate->settings(['locale' => 'es'])->isoFormat('dddd D [de] MMMM'));

    expect($html)->toContain(e($expected));
});

test('un invitado añadido con el plazo de respuesta vencido no recibe la invitación', function () {
    $this->meetup->update(['status' => 'open', 'response_deadline_at' => now()->subHour()]);
    $leo = Player::create(['created_by' => $this->owner->id, 'name' => 'Leo', 'is_active' => true, 'contact_email' => 'leo@example.com']);
    $invitation = $this->meetup->invitations()->create(['player_id' => $leo->id, 'display_name' => 'Leo']);

    app(MeetupGuestNotifier::class)->guestsAdded($this->meetup->fresh(), [$invitation->id]);

    Notification::assertNothingSent();
});

test('una invitación en cola no sale si el plazo de respuesta vence mientras espera', function () {
    $this->meetup->update(['response_deadline_at' => now()->addDay()]);
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $invitation = queuedNoticeFor($this->ana);

    expect(stillSends($invitation))->toBeTrue();

    $this->travel(2)->days();
    expect(stillSends($invitation))->toBeFalse();
});

test('el recordatorio de asistencia en cola no sale si el plazo cambia, desaparece o vence', function () {
    $deadline = now()->addHour()->startOfMinute();
    $this->meetup->update(['status' => 'open', 'response_deadline_at' => $deadline]);
    app(MeetupGuestNotifier::class)->attendanceReminder($this->meetup->fresh());
    $reminder = queuedNoticeFor($this->ana);

    expect(stillSends($reminder))->toBeTrue();

    $this->meetup->update(['response_deadline_at' => $deadline->copy()->addDay()]);
    expect(stillSends($reminder))->toBeFalse();

    $this->meetup->update(['response_deadline_at' => null]);
    expect(stillSends($reminder))->toBeFalse();

    $this->meetup->update(['response_deadline_at' => $deadline]);
    expect(stillSends($reminder))->toBeTrue();

    $this->travel(2)->hours();
    expect(stillSends($reminder))->toBeFalse();
});

test('el recordatorio de votar en cola no sale si el plazo de la votación cambia o vence', function () {
    $this->meetup->update(['status' => 'closed']);
    $deadline = now()->addHour()->startOfMinute();
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'open');
    $poll->update(['voting_deadline_at' => $deadline]);
    app(MeetupGuestNotifier::class)->votingReminder($poll->fresh());
    $reminder = queuedNoticeFor($this->ana);

    expect(stillSends($reminder))->toBeTrue();

    $poll->update(['voting_deadline_at' => $deadline->copy()->addDay()]);
    expect(stillSends($reminder))->toBeFalse();

    $poll->update(['voting_deadline_at' => $deadline]);
    $this->travel(2)->hours();
    expect(stillSends($reminder))->toBeFalse();
});

test('regenerar el enlace descarta el recordatorio anterior y admite el nuevo', function () {
    $this->meetup->update(['status' => 'open', 'response_deadline_at' => now()->addHour()]);
    $guest = $this->meetup->invitations()->where('player_id', $this->ana->id)->sole();
    $notifier = app(MeetupGuestNotifier::class);
    $notifier->attendanceReminder($this->meetup->fresh());
    $previous = queuedNoticeFor($this->ana);
    expect(stillSends($previous))->toBeTrue();

    $this->actingAs($this->owner)->post(route('meetups.guests.recovery', [$this->meetup, $guest->id]))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(stillSends($previous))->toBeFalse();

    Notification::fake();
    $notifier->attendanceReminder($this->meetup->fresh());
    $current = queuedNoticeFor($this->ana);
    expect($current->actionUrl)->not->toBe($previous->actionUrl)
        ->and(stillSends($current))->toBeTrue();
});

test('la invitación en cola sigue vinculada al jugador original', function () {
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $notice = queuedNoticeFor($this->ana);
    $this->meetup->invitations()->where('player_id', $this->ana->id)->update(['player_id' => null]);

    expect(stillSends($notice))->toBeFalse();
});

test('descarta el aviso de cancelación si la quedada ya se eliminó', function () {
    $this->meetup->update(['status' => 'open']);
    $this->actingAs($this->owner)->patch(route('meetups.cancel', $this->meetup))->assertRedirect();
    $notice = queuedNoticeFor($this->ana);
    expect(stillSends($notice))->toBeTrue();

    $this->meetup->delete();
    expect(stillSends($notice))->toBeFalse();
});

test('un aviso de apertura en cola solo llega si aún se puede votar con ese plazo', function (string $change) {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'open');
    $poll->update(['voting_deadline_at' => now()->addHour()]);
    app(MeetupGuestNotifier::class)->pollOpened($poll->fresh());
    $notice = queuedNoticeFor($this->ana);
    expect(stillSends($notice))->toBeTrue();

    $participant = $poll->participants()->where('player_id', $this->ana->id)->sole();
    match ($change) {
        'votó' => $participant->votes()->create([
            'poll_id' => $poll->id, 'poll_candidate_id' => $poll->candidates()->first()->id, 'position' => 1,
        ]),
        'retirado' => $participant->delete(),
        'aplazado' => $poll->update(['voting_deadline_at' => now()->addHours(2)]),
        'vencido' => $this->travel(2)->hours(),
    };

    expect(stillSends($notice))->toBeFalse();
})->with(['votó', 'retirado', 'aplazado', 'vencido']);

test('el aviso conjunto no anuncia una partida manual eliminada o desvinculada', function (string $change) {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);
    foreach ($this->games as $game) {
        $play = Play::create([
            'created_by' => $this->owner->id, 'game_id' => $game->id, 'meetup_id' => $this->meetup->id,
            'played_at' => $this->meetup->starts_on,
        ]);
        $play->players()->attach($this->ana->id);
    }

    $plays = Play::query()->orderBy('id')->get();
    app(MeetupGuestNotifier::class)->playsRecorded($plays);
    $notice = queuedNoticeFor($this->ana);
    expect($notice->lines)->toHaveCount(2)->and(stillSends($notice))->toBeTrue();

    match ($change) {
        'borrada' => $plays->last()->delete(),
        'desvinculada' => $plays->last()->update(['meetup_id' => null]),
        'sin invitado' => $plays->last()->players()->detach($this->ana->id),
    };

    expect(stillSends($notice))->toBeFalse();
})->with(['borrada', 'desvinculada', 'sin invitado']);

test('un resultado pendiente se descarta si cambia la votación o sus participantes', function (string $change) {
    $this->meetup->update(['status' => 'closed']);
    $poll = guestPoll($this->meetup, [$this->ana, $this->miki], $this->games->all(), 'closed');
    $participant = $poll->participants()->where('player_id', $this->miki->id)->sole();
    $vote = $participant->votes()->create([
        'poll_id' => $poll->id, 'poll_candidate_id' => $poll->candidates()->first()->id, 'position' => 1,
    ]);
    app(MeetupGuestNotifier::class)->pollDecided($poll);
    $notice = queuedNoticeFor($this->ana);
    expect(stillSends($notice))->toBeTrue();

    match ($change) {
        'eliminada' => $poll->delete(),
        'reabierta' => $poll->update(['status' => 'open']),
        'retirado' => $poll->participants()->where('player_id', $this->ana->id)->delete(),
        'otro ganador' => $vote->update(['poll_candidate_id' => $poll->candidates()->orderByDesc('id')->first()->id]),
    };
    expect(stillSends($notice))->toBeFalse();
})->with(['eliminada', 'reabierta', 'retirado', 'otro ganador']);

test('el aviso de empate caduca al sortear y una ronda sin votos no promete sorteo', function () {
    $this->meetup->update(['status' => 'closed']);
    $players = [$this->ana, $this->miki];
    $poll = guestPoll($this->meetup, $players, $this->games->all(), 'closed');
    $round = Poll::create([
        'created_by' => $this->owner->id, 'name' => 'Desempate', 'token' => 'NOTICE-ROUND',
        'status' => 'closed', 'tie_break_for_poll_id' => $poll->id, 'single_choice' => true, 'ranking_slots' => 1,
    ]);
    foreach ($players as $i => $player) {
        $round->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
        $round->candidates()->create(['game_id' => $this->games[$i]->id]);
    }

    $tie = function (Poll $target) use ($players) {
        foreach ($players as $i => $player) {
            $target->participants()->where('player_id', $player->id)->sole()->votes()->create([
                'poll_id' => $target->id,
                'poll_candidate_id' => $target->candidates()->where('game_id', $this->games[$i]->id)->sole()->id,
                'position' => 1,
            ]);
        }
    };
    $notifier = app(MeetupGuestNotifier::class);
    $tie($poll);
    $notifier->pollDecided($round);
    Notification::assertNothingSent();

    $tie($round);
    $notifier->pollDecided($round);
    $pending = queuedNoticeFor($this->ana);
    expect($pending->actionLabel)->toBe('Ver el resultado')
        ->and(stillSends($pending))->toBeTrue();

    Notification::fake();
    $this->actingAs($this->owner)->post(route('polls.tie-break.draw', $poll))
        ->assertSessionHasNoErrors()->assertRedirect();
    $final = queuedNoticeFor($this->ana);
    expect(stillSends($pending))->toBeFalse()
        ->and(stillSends($final))->toBeTrue()
        ->and($final->actionLabel)->toBe('Descubrir el ganador');

    $this->post(route('polls.tie-break.draw', $poll))->assertSessionHasNoErrors();
    expect(queuedNoticeFor($this->ana)->actionLabel)->toBe($final->actionLabel);
});
