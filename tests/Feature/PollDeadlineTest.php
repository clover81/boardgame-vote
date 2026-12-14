<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Notifications\PollDeadlinePassedWithoutVotes;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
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

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-12',
        'status' => 'closed',
    ]);

    foreach ([$this->ana, $this->miki] as $guest) {
        $this->meetup->invitations()->create(['player_id' => $guest->id, 'display_name' => $guest->name, 'first_game' => 'yes', 'responded_at' => now()]);
    }

    $this->poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos · Juego 1',
        'token' => Str::upper(Str::random(10)),
        'status' => 'open',
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 1,
    ]);

    foreach ([$this->ana, $this->miki] as $guest) {
        $this->poll->participants()->create(['player_id' => $guest->id, 'display_name' => $guest->name]);
    }

    $this->games = collect(['Azul', 'Cascadia'])->map(function ($name) {
        $game = Game::create(['name' => $name, 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);
        $this->poll->candidates()->create(['game_id' => $game->id]);

        return $game;
    });

    $this->vote = function (Player $player, Game $game): void {
        $participant = $this->poll->participants()->where('player_id', $player->id)->firstOrFail();
        $participant->votes()->create([
            'poll_id' => $this->poll->id,
            'poll_candidate_id' => $this->poll->candidates()->where('game_id', $game->id)->value('id'),
            'position' => 1,
        ]);
    };

    $this->deadline = fn (string $time) => $this->poll->update([
        'voting_deadline_at' => Carbon::parse($time, 'Europe/Madrid')->utc(),
    ]);
});

afterEach(fn () => Carbon::setTestNow());

test('the organizer can set, change and remove the voting deadline', function () {
    $this->actingAs($this->owner)
        ->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => '2026-12-11T21:00'])
        ->assertSessionHasNoErrors();

    expect($this->poll->fresh()->voting_deadline_at->setTimezone('Europe/Madrid')->format('Y-m-d H:i'))
        ->toBe('2026-12-11 21:00');

    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.voting_deadline', '2026-12-11T21:00')
            ->where('poll.voting_deadline_label', 'mañana a las 21:00'));

    $this->actingAs($this->owner)
        ->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => null])
        ->assertSessionHasNoErrors();

    expect($this->poll->fresh()->voting_deadline_at)->toBeNull();
});

test('the deadline must be in the future and the poll not closed', function () {
    $this->actingAs($this->owner)
        ->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => '2026-12-10T09:00'])
        ->assertSessionHasErrors('voting_deadline_at');

    $this->poll->update(['status' => 'closed']);

    $this->actingAs($this->owner)
        ->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => '2026-12-11T21:00'])
        ->assertSessionHasErrors('voting_deadline_at');
});

test('only the organizer can change the deadline', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => '2026-12-11T21:00'])
        ->assertForbidden();
});

test('guests who have not voted are reminded four hours before', function () {
    ($this->vote)($this->miki, $this->games[0]);
    ($this->deadline)('2026-12-10 13:00');

    $this->artisan('polls:process-deadlines')->assertSuccessful();
    $this->artisan('polls:process-deadlines');

    Notification::assertSentTimes(MeetupPhaseChanged::class, 1);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ana@example.com'
            && $notification->lines === ['La votación se cierra hoy a las 13:00. Si no votas, se decidirá sin tu voto.']);
    expect($this->poll->fresh()->status)->toBe('open');
});

test('an expired poll with votes closes itself and announces the winner', function () {
    ($this->vote)($this->ana, $this->games[1]);
    ($this->deadline)('2026-12-10 09:55');

    $this->artisan('polls:process-deadlines')->assertSuccessful();

    expect($this->poll->fresh()->status)->toBe('closed');
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->actionLabel === 'Descubrir el ganador');
});

test('an expired poll without votes stays open and the organizer is told once', function () {
    ($this->deadline)('2026-12-10 09:55');

    $this->artisan('polls:process-deadlines');
    $this->artisan('polls:process-deadlines');

    expect($this->poll->fresh()->status)->toBe('open');
    Notification::assertSentToTimes($this->owner, PollDeadlinePassedWithoutVotes::class, 1);
});

test('a new deadline resets the reminder and the organizer notice', function () {
    $this->poll->forceFill(['voting_reminder_sent_at' => now(), 'voting_deadline_notified_at' => now()])->saveQuietly();

    ($this->deadline)('2026-12-11 21:00');

    expect($this->poll->fresh())
        ->voting_reminder_sent_at->toBeNull()
        ->voting_deadline_notified_at->toBeNull();
});

test('the voting email mentions the deadline', function () {
    $this->poll->update(['status' => 'draft']);
    ($this->deadline)('2026-12-11 21:00');

    $this->actingAs($this->owner)->patch(route('polls.open', $this->poll))->assertRedirect();

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => in_array('Tienes hasta mañana a las 21:00.', $notification->lines, true));
});

test('a vote after the deadline is refused at once if somebody had already voted', function () {
    ($this->vote)($this->ana, $this->games[0]);
    ($this->deadline)('2026-12-10 09:58');
    $miki = $this->poll->participants()->where('player_id', $this->miki->id)->firstOrFail();

    // Antes de que pase el proceso programado.
    $this->post(route('vote.participant.store', [$this->poll->token, $miki->vote_token]), [
        'first_candidate_id' => $this->poll->candidates()->where('game_id', $this->games[1]->id)->value('id'),
    ])->assertSessionHasErrors(['vote' => 'El plazo para votar ya ha terminado.']);

    expect($this->poll->fresh()->status)->toBe('closed')
        ->and($miki->votes()->count())->toBe(0);
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class,
        fn (MeetupPhaseChanged $notification) => $notification->actionLabel === 'Descubrir el ganador');

    // El proceso programado ya no tiene nada que hacer.
    $this->artisan('polls:process-deadlines')->expectsOutputToContain('Cerradas: 0');
});

test('until the deadline a vote is accepted as usual', function () {
    ($this->vote)($this->ana, $this->games[0]);
    ($this->deadline)('2026-12-10 10:01');
    $miki = $this->poll->participants()->where('player_id', $this->miki->id)->firstOrFail();

    $this->post(route('vote.participant.store', [$this->poll->token, $miki->vote_token]), [
        'first_candidate_id' => $this->poll->candidates()->where('game_id', $this->games[1]->id)->value('id'),
    ])->assertSessionHasNoErrors();

    expect($this->poll->fresh()->status)->toBe('open')
        ->and($miki->votes()->count())->toBe(1);
});

test('after a deadline without votes the poll stays open, the vote counts and the organizer is told once', function () {
    ($this->deadline)('2026-12-10 09:58');
    $ana = $this->poll->participants()->where('player_id', $this->ana->id)->firstOrFail();

    $this->post(route('vote.participant.store', [$this->poll->token, $ana->vote_token]), [
        'first_candidate_id' => $this->poll->candidates()->where('game_id', $this->games[0]->id)->value('id'),
    ])->assertSessionHasNoErrors();

    $this->artisan('polls:process-deadlines');

    expect($this->poll->fresh()->status)->toBe('open')
        ->and($ana->votes()->count())->toBe(1);
    Notification::assertSentToTimes($this->owner, PollDeadlinePassedWithoutVotes::class, 1);

    // El invitado ya no ve una hora de cierre que pasó; el organizador sí sabe que venció.
    // (Sin quedada, el enlace clásico muestra la votación en vez de redirigir.)
    $this->poll->update(['meetup_id' => null, 'meetup_slot' => null]);
    $this->get(route('vote.participant.show', [$this->poll->token, $ana->vote_token]))
        ->assertInertia(fn (Assert $page) => $page->where('poll.voting_deadline_label', null));
    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.voting_deadline_passed', true)
            ->where('poll.voting_deadline_label', 'hoy a las 9:58'));
});

test('a draft whose deadline has passed cannot be opened until it is changed', function () {
    $this->poll->update(['status' => 'draft']);
    ($this->deadline)('2026-12-10 09:58');

    $this->actingAs($this->owner)->patch(route('polls.open', $this->poll))
        ->assertSessionHasErrors(['poll' => 'El plazo para votar ya ha pasado. Cámbialo o quítalo antes de abrir la votación.']);
    expect($this->poll->fresh()->status)->toBe('draft');

    $this->patch(route('polls.deadline', $this->poll), ['voting_deadline_at' => null])->assertSessionHasNoErrors();
    $this->patch(route('polls.open', $this->poll))->assertSessionHasNoErrors();
    expect($this->poll->fresh()->status)->toBe('open');
});

test('a voting deadline moved after the first lookup is not reminded early', function () {
    ($this->deadline)('2026-12-10 13:00');

    // Entre la consulta inicial y el bloqueo, el organizador amplía el plazo.
    $moved = false;
    DB::listen(function (QueryExecuted $query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'voting_reminder_sent_at')) {
            $moved = true;
            DB::table('polls')->where('id', $this->poll->id)
                ->update(['voting_deadline_at' => Carbon::parse('2026-12-12 20:00', 'Europe/Madrid')->utc()]);
        }
    });

    $this->artisan('polls:process-deadlines')->expectsOutputToContain('Recordatorios: 0');

    expect($moved)->toBeTrue()
        ->and($this->poll->fresh()->voting_reminder_sent_at)->toBeNull();
    Notification::assertNothingSent();
});
