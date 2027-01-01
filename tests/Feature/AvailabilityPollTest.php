<?php

use App\Actions\Availability\ConvertAvailabilityToMeetup;
use App\Jobs\SendAccountPush;
use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\Availability\AvailabilityPollList;
use App\Support\Availability\StaleAvailabilityOption;
use App\Support\GuestNoticeRelevance;
use Carbon\Carbon;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// «Buscar fecha entre todos»: crear, responder, coincidencias, permisos,
// cierre y conversión en sesión. Hora fija: domingo 10 de enero de 2027.

beforeEach(function () {
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2027-01-10 12:00', 'Europe/Madrid'));
    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();

    $this->owner = User::factory()->create(['name' => 'Olga']);
    $this->player = fn (string $name, array $extra = []) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name, 'is_active' => true,
        'contact_email' => strtolower($name).'@example.com', ...$extra,
    ]);
    $this->ana = ($this->player)('Ana');
    $this->bea = ($this->player)('Bea');
    $this->carlos = ($this->player)('Carlos');

    $this->payload = fn (array $overrides = []) => [
        'name' => 'Sábado de juegos',
        'description' => null,
        'days' => [
            ['date' => '2027-01-15', 'start' => '18:00', 'end' => '23:00'],
            ['date' => '2027-01-16', 'start' => '17:00', 'end' => '01:00'],
        ],
        'min_duration_minutes' => null,
        'responses_close_at' => null,
        'player_ids' => [$this->ana->id, $this->bea->id, $this->carlos->id],
        'include_self' => true,
        'submission_key' => (string) Str::uuid(),
        ...$overrides,
    ];

    $this->create = function (array $overrides = []): AvailabilityPoll {
        $this->actingAs($this->owner)->post('/availability', ($this->payload)($overrides))->assertRedirect();

        return AvailabilityPoll::query()->latest('id')->firstOrFail();
    };

    $this->participant = fn (AvailabilityPoll $poll, Player $player) => AvailabilityParticipant::query()
        ->where('availability_poll_id', $poll->id)->where('player_id', $player->id)->firstOrFail();

    $this->guestUrl = fn (AvailabilityPoll $poll, AvailabilityParticipant $p) => parse_url(AvailabilityPersonalLink::url($poll, $p), PHP_URL_PATH);

    // Franjas en índices de media hora del día: [día, desde, hasta, estado].
    $this->answer = function (AvailabilityPoll $poll, AvailabilityParticipant $p, array $ranges, array $extra = []) {
        $windows = $poll->windows()->get()->values();
        $p->refresh();
        $poll->refresh();

        return $this->put(($this->guestUrl)($poll, $p), [
            'ranges' => array_map(fn ($r) => ['window' => $windows[$r[0]]->id, 'from' => $r[1], 'to' => $r[2], 'state' => $r[3] ?? 'yes'], $ranges),
            'unavailable' => false,
            'version' => $p->version,
            'revision' => $poll->revision,
            ...$extra,
        ]);
    };
});

afterEach(fn () => Carbon::setTestNow());

it('creates a poll with its days in real instants, guests and the organizer', function () {
    $poll = ($this->create)();

    expect($poll->status)->toBe('open')->and($poll->purpose)->toBe('meetup');
    $windows = $poll->windows()->get();
    expect($windows)->toHaveCount(2)
        ->and($windows[0]->starts_at->toIso8601String())->toBe('2027-01-15T17:00:00+00:00')
        // El sábado termina a la 01:00 del domingo.
        ->and($windows[1]->ends_at->toIso8601String())->toBe('2027-01-17T00:00:00+00:00');

    $participants = $poll->participants()->get();
    expect($participants)->toHaveCount(4)
        ->and($participants->where('is_organizer', true)->first()->display_name)->toBe('Olga')
        ->and($participants->whereNull('responded_at'))->toHaveCount(4);

    // Invitación por correo a cada invitado, nunca al organizador.
    Notification::assertSentOnDemandTimes(MeetupPhaseChanged::class, 3);
    Notification::assertSentOnDemand(MeetupPhaseChanged::class, function (MeetupPhaseChanged $mail, array $channels, AnonymousNotifiable $to) {
        return $to->routes['mail'] === 'ana@example.com'
            && str_contains($mail->actionUrl, '/fechas/')
            && str_contains($mail->subject, 'Olga busca fecha');
    });
});

it('does not duplicate a poll sent twice with the same key', function () {
    $payload = ($this->payload)();
    $this->actingAs($this->owner)->post('/availability', $payload)->assertRedirect();
    $this->actingAs($this->owner)->post('/availability', $payload)->assertRedirect();

    expect(AvailabilityPoll::count())->toBe(1);
});

it('only invites active players of the same account', function () {
    $stranger = Player::create(['created_by' => User::factory()->create()->id, 'name' => 'Intruso', 'is_active' => true]);
    $retired = ($this->player)('Retirado', ['is_active' => false]);

    $this->actingAs($this->owner)->post('/availability', ($this->payload)(['player_ids' => [$stranger->id]]))
        ->assertSessionHasErrors('player_ids.0');
    $this->actingAs($this->owner)->post('/availability', ($this->payload)(['player_ids' => [$retired->id]]))
        ->assertSessionHasErrors('player_ids');

    expect(AvailabilityPoll::count())->toBe(0);
});

it('rejects times that do not exist on the spring clock change', function () {
    $this->actingAs($this->owner)->post('/availability', ($this->payload)([
        'days' => [['date' => '2027-03-28', 'start' => '02:30', 'end' => '05:00']],
    ]))->assertSessionHasErrors('days.0.start');

    // Y acepta la noche del sábado anterior, que dura una hora menos.
    $poll = ($this->create)(['days' => [['date' => '2027-03-27', 'start' => '22:00', 'end' => '03:00']]]);
    $window = $poll->windows()->first();
    expect($window->starts_at->diffInMinutes($window->ends_at))->toEqual(240);
});

it('validates days, times and a minimum longer than every day', function () {
    $this->actingAs($this->owner);
    $this->post('/availability', ($this->payload)(['days' => []]))->assertSessionHasErrors('days');
    $this->post('/availability', ($this->payload)(['days' => [['date' => '2027-01-05', 'start' => '18:00', 'end' => '22:00']]]))->assertSessionHasErrors('days.0.date');
    $this->post('/availability', ($this->payload)(['days' => [['date' => '2027-01-15', 'start' => '18:15', 'end' => '22:00']]]))->assertSessionHasErrors('days.0.start');
    $this->post('/availability', ($this->payload)(['min_duration_minutes' => 600]))->assertSessionHasErrors('min_duration_minutes');
    $this->post('/availability', ($this->payload)(['responses_close_at' => '2027-01-09T10:00']))->assertSessionHasErrors('responses_close_at');
});

it('lets a guest save several ranges, merges them and keeps yes over maybe', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);

    ($this->answer)($poll, $ana, [[0, 0, 4], [0, 2, 6, 'maybe'], [0, 6, 8], [1, 2, 6, 'maybe']])->assertRedirect();

    $ana->refresh();
    expect($ana->responded_at)->not->toBeNull()->and($ana->version)->toBe(1)->and($ana->unavailable)->toBeFalse();
    $ranges = $ana->ranges()->orderBy('starts_at')->get()->map(fn ($r) => [$r->starts_at->setTimezone('Europe/Madrid')->format('d H:i'), $r->ends_at->setTimezone('Europe/Madrid')->format('d H:i'), $r->state])->all();
    expect($ranges)->toBe([
        ['15 18:00', '15 20:00', 'yes'],
        ['15 20:00', '15 21:00', 'maybe'],
        ['15 21:00', '15 22:00', 'yes'],
        ['16 18:00', '16 20:00', 'maybe'],
    ]);
});

it('rejects ranges outside the grid of their day and unknown days', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);

    ($this->answer)($poll, $ana, [[0, 0, 11]])->assertSessionHasErrors('ranges.0.to'); // 18:00–23:00 son 10
    $this->put(($this->guestUrl)($poll, $ana), ['ranges' => [['window' => 999999, 'from' => 0, 'to' => 1, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1])
        ->assertSessionHasErrors('ranges.0.window');
    expect($ana->fresh()->responded_at)->toBeNull();
});

it('tells «no puedo ningún día» apart from not having answered', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);

    ($this->answer)($poll, $ana, [])->assertSessionHasErrors('ranges');
    ($this->answer)($poll, $ana, [[0, 0, 2]], ['unavailable' => true])->assertSessionHasErrors('ranges');
    ($this->answer)($poll, $ana, [], ['unavailable' => true])->assertRedirect();

    expect($ana->fresh())->unavailable->toBeTrue()->responded_at->not->toBeNull();

    $this->actingAs($this->owner)->get("/availability/{$poll->id}")->assertInertia(fn (Assert $page) => $page
        ->where('poll.responded', 1)
        ->where('participants', fn ($participants) => collect($participants)->firstWhere('id', $ana->id)['unavailable'] === true
            && collect($participants)->firstWhere('name', 'Bea')['responded'] === false));
});

it('refuses a stale save from another tab without losing the newer one', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);
    $url = ($this->guestUrl)($poll, $ana);
    $window = $poll->windows()->first()->id;

    $this->put($url, ['ranges' => [['window' => $window, 'from' => 0, 'to' => 4, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1])->assertRedirect();
    // La otra pestaña aún cree que la versión es 0.
    $this->put($url, ['ranges' => [['window' => $window, 'from' => 6, 'to' => 8, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1])
        ->assertSessionHasErrors('version');

    expect($ana->fresh()->version)->toBe(1)
        ->and($ana->ranges()->count())->toBe(1);
});

it('refuses a save made with days that have changed since', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);

    $this->actingAs($this->owner)->patch("/availability/{$poll->id}", ($this->payload)([
        'days' => [['date' => '2027-01-15', 'start' => '19:00', 'end' => '23:00']],
        'submission_key' => null,
    ]))->assertRedirect();
    expect($poll->fresh()->revision)->toBe(2);

    $this->put(($this->guestUrl)($poll, $ana), ['ranges' => [['window' => $poll->windows()->first()->id, 'from' => 0, 'to' => 2, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1])
        ->assertSessionHasErrors('revision');
});

it('clips ranges when a day gets shorter and drops removed days', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);
    ($this->answer)($poll, $ana, [[0, 0, 10], [1, 0, 4]])->assertRedirect(); // viernes 18–23, sábado 17–19

    $this->actingAs($this->owner)->patch("/availability/{$poll->id}", ($this->payload)([
        'days' => [['date' => '2027-01-15', 'start' => '20:00', 'end' => '22:00']],
        'submission_key' => null,
    ]))->assertRedirect();

    $ranges = $ana->ranges()->get();
    expect($ranges)->toHaveCount(1)
        ->and($ranges[0]->starts_at->setTimezone('Europe/Madrid')->format('H:i'))->toBe('20:00')
        ->and($ranges[0]->ends_at->setTimezone('Europe/Madrid')->format('H:i'))->toBe('22:00');
});

it('lets the organizer answer for himself and for a guest, and the guest take it back', function () {
    $poll = ($this->create)();
    $window = $poll->windows()->first()->id;
    $me = AvailabilityParticipant::query()->where('availability_poll_id', $poll->id)->where('is_organizer', true)->first();
    $bea = ($this->participant)($poll, $this->bea);

    $this->actingAs($this->owner)->put("/availability/{$poll->id}/participants/{$me->id}", ['ranges' => [['window' => $window, 'from' => 0, 'to' => 6, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1])->assertRedirect();
    $this->actingAs($this->owner)->put("/availability/{$poll->id}/participants/{$bea->id}", ['ranges' => [['window' => $window, 'from' => 2, 'to' => 6, 'state' => 'maybe']], 'unavailable' => false, 'version' => 0, 'revision' => 1])->assertRedirect();

    expect($me->fresh()->answered_by_organizer)->toBeFalse()
        ->and($bea->fresh()->answered_by_organizer)->toBeTrue();

    // Bea lo cambia con su enlace: ya es suya.
    ($this->answer)($poll, $bea, [[0, 0, 10]])->assertRedirect();
    expect($bea->fresh())->answered_by_organizer->toBeFalse()->version->toBe(2);
});

it('keeps other accounts out of every organizer route', function () {
    $poll = ($this->create)();
    $other = User::factory()->create();
    $bea = ($this->participant)($poll, $this->bea);

    $this->actingAs($other)->get("/availability/{$poll->id}")->assertNotFound();
    $this->actingAs($other)->get("/availability/{$poll->id}/edit")->assertNotFound();
    $this->actingAs($other)->patch("/availability/{$poll->id}/close")->assertNotFound();
    $this->actingAs($other)->put("/availability/{$poll->id}/participants/{$bea->id}", ['ranges' => [], 'unavailable' => true, 'version' => 0, 'revision' => 1])->assertNotFound();
    $this->actingAs($other)->post("/availability/{$poll->id}/convert", ['window' => 1, 'start' => now()->toIso8601String(), 'name' => 'x', 'player_ids' => [$this->bea->id]])->assertNotFound();
    $this->actingAs($other)->delete("/availability/{$poll->id}")->assertNotFound();

    expect($poll->fresh()->status)->toBe('open')->and($bea->fresh()->responded_at)->toBeNull();
    auth()->logout();
    $this->get("/availability/{$poll->id}")->assertRedirect();
});

it('protects personal links: tampered, swapped or rotated codes fail', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);
    $bea = ($this->participant)($poll, $this->bea);
    $anaCode = AvailabilityPersonalLink::code($poll, $ana);

    $this->get(($this->guestUrl)($poll, $ana))->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    // El código de Ana no abre la página de Bea.
    $this->get("/fechas/{$bea->id}/{$anaCode}")->assertNotFound();
    $this->get("/fechas/{$ana->id}/".str_repeat('A', 43))->assertNotFound();

    $this->actingAs($this->owner)->post("/availability/{$poll->id}/participants/{$ana->id}/link")->assertRedirect();
    auth()->logout();
    $this->get("/fechas/{$ana->id}/{$anaCode}")->assertNotFound();
    $this->get(($this->guestUrl)($poll, $ana->fresh()))->assertOk();
});

it('never serves a personal link with a meetup credential, nor the other way round', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);
    $code = AvailabilityPersonalLink::code($poll, $ana);

    // Mismo id y mismo código en la ruta corta de las sesiones: no es una invitación.
    $this->get("/voy/{$ana->id}/{$code}")->assertNotFound();
});

it('shows the guest only their own marks and counts for the rest', function () {
    $poll = ($this->create)();
    $ana = ($this->participant)($poll, $this->ana);
    $bea = ($this->participant)($poll, $this->bea);
    ($this->answer)($poll, $bea, [[0, 0, 6]])->assertRedirect();
    ($this->answer)($poll, $ana, [[0, 2, 8]])->assertRedirect();

    $this->get(($this->guestUrl)($poll, $ana))->assertInertia(fn (Assert $page) => $page
        ->component('availability/guest')
        ->where('me.id', $ana->id)
        ->missing('participants')
        ->where('options.0.yes_count', 2)
        ->missing('options.0.yes')
        ->missing('options.0.no')
        ->where('poll.responded', 2));
});

it('ranks the real overlaps for the organizer with who is in each group', function () {
    $poll = ($this->create)();
    [$ana, $bea, $carlos] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea), ($this->participant)($poll, $this->carlos)];
    ($this->answer)($poll, $ana, [[0, 0, 6]]);            // viernes 18–21
    ($this->answer)($poll, $bea, [[0, 2, 10]]);           // viernes 19–23
    ($this->answer)($poll, $carlos, [[0, 4, 10, 'maybe']]); // viernes 20–23, quizá

    $this->actingAs($this->owner)->get("/availability/{$poll->id}")->assertInertia(fn (Assert $page) => $page
        ->component('availability/show')
        // Mismos seguros: primero la más larga; la de tres (uno quizá) no se pierde.
        ->where('options.0.time_label', '19:00–21:00')
        ->where('options.0.yes', [$ana->id, $bea->id])
        ->where('options.0.maybe', [])
        ->where('options.1.time_label', '20:00–21:00')
        ->where('options.1.yes', [$ana->id, $bea->id])
        ->where('options.1.maybe', [$carlos->id])
        ->where('heat.0.level', 3)
        ->where('heat.1.level', 0));
});

it('closes, reopens and stops accepting answers when the deadline passes', function () {
    $poll = ($this->create)(['responses_close_at' => '2027-01-12T20:00']);
    $ana = ($this->participant)($poll, $this->ana);

    $this->actingAs($this->owner)->patch("/availability/{$poll->id}/close")->assertRedirect();
    auth()->logout();
    ($this->answer)($poll, $ana, [[0, 0, 2]])->assertSessionHasErrors('closed');

    $this->actingAs($this->owner)->patch("/availability/{$poll->id}/reopen")->assertRedirect();
    auth()->logout();
    ($this->answer)($poll, $ana, [[0, 0, 2]])->assertRedirect();

    Carbon::setTestNow(Carbon::parse('2027-01-12 20:00', 'Europe/Madrid'));
    ($this->answer)($poll, $ana, [[0, 0, 4]])->assertSessionHasErrors('closed');
});

it('reminds pending guests the day before and closes on the deadline', function () {
    $poll = ($this->create)(['responses_close_at' => '2027-01-12T20:00']);
    ($this->answer)($poll, ($this->participant)($poll, $this->ana), [[0, 0, 4]]);
    Notification::fake();

    Carbon::setTestNow(Carbon::parse('2027-01-11 21:00', 'Europe/Madrid'));
    $this->artisan('availability:process-deadlines')->assertSuccessful();
    $this->artisan('availability:process-deadlines')->assertSuccessful();
    // Bea y Carlos, una vez; Ana ya respondió.
    Notification::assertSentOnDemandTimes(MeetupPhaseChanged::class, 2);

    Carbon::setTestNow(Carbon::parse('2027-01-12 20:05', 'Europe/Madrid'));
    $this->artisan('availability:process-deadlines')->assertSuccessful();
    expect($poll->fresh())->status->toBe('closed')->closed_notice_sent_at->not->toBeNull();
});

it('drops a queued reminder if the guest answers or the deadline moves', function () {
    $poll = ($this->create)(['responses_close_at' => '2027-01-12T20:00']);
    $bea = ($this->participant)($poll, $this->bea);
    $context = ['kind' => 'availability_reminder', 'invitation' => $bea->id, 'deadline' => $poll->responses_close_at->toIso8601String()];
    $url = AvailabilityPersonalLink::url($poll, $bea);

    expect(GuestNoticeRelevance::stillRelevant($context, $this->bea->id, $url))->toBeTrue();
    ($this->answer)($poll, $bea, [[0, 0, 2]]);
    expect(GuestNoticeRelevance::stillRelevant($context, $this->bea->id, $url))->toBeFalse();

    // Tras rotar el enlace, el aviso con el enlace antiguo tampoco sale.
    $invite = ['kind' => 'availability_invitation', 'invitation' => $bea->id];
    AvailabilityPersonalLink::rotate($bea);
    expect(GuestNoticeRelevance::stillRelevant($invite, $this->bea->id, $url))->toBeFalse();
});

it('shows a summary before converting and creates one draft meetup only', function () {
    $poll = ($this->create)();
    [$ana, $bea] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea)];
    ($this->answer)($poll, $ana, [[1, 2, 10]]); // sábado 18–22
    ($this->answer)($poll, $bea, [[1, 4, 14]]); // sábado 19–00

    $this->actingAs($this->owner)->get("/availability/{$poll->id}/convert")->assertInertia(fn (Assert $page) => $page
        ->component('availability/convert')
        ->where('option.time_label', '19:00–22:00')
        ->where('option.yes', [$ana->id, $bea->id])
        ->has('participants', 4));

    $option = $this->get("/availability/{$poll->id}/convert")->viewData('page')['props']['option'];
    $send = fn () => $this->post("/availability/{$poll->id}/convert", [
        'option' => $option['key'], 'name' => 'Sábado de juegos',
        'player_ids' => [$this->ana->id, $this->bea->id, $this->carlos->id],
    ]);

    $send()->assertRedirect();
    $send()->assertRedirect();

    expect(Meetup::count())->toBe(1);
    $meetup = Meetup::first();
    expect($meetup)->status->toBe('draft')
        ->and($meetup->starts_on->toDateString())->toBe('2027-01-16')
        ->and($meetup->first_game_time)->toStartWith('19:00')
        ->and($meetup->invitations()->count())->toBe(3)
        // Nadie queda confirmado: estar disponible no es asistir.
        ->and($meetup->invitations()->whereNotNull('responded_at')->count())->toBe(0)
        ->and($poll->fresh())->status->toBe('converted')->meetup_id->toBe($meetup->id);

    $this->get("/availability/{$poll->id}/convert")->assertRedirect("/meetups/{$meetup->id}");
    $this->get("/meetups/{$meetup->id}")->assertInertia(fn (Assert $page) => $page->where('fromAvailability', $poll->id));
});

it('refuses conversions with unknown options, in the past or with foreign players', function () {
    $poll = ($this->create)();
    ($this->answer)($poll, ($this->participant)($poll, $this->ana), [[0, 0, 4]]);
    $stranger = Player::create(['created_by' => User::factory()->create()->id, 'name' => 'Intruso', 'is_active' => true]);
    $this->actingAs($this->owner);
    $key = $this->get("/availability/{$poll->id}/convert")->viewData('page')['props']['option']['key'];

    // Una clave que no es de ninguna opción: nada de elegir otra por su cuenta.
    $this->post("/availability/{$poll->id}/convert", ['option' => 'inventada', 'name' => 'x', 'player_ids' => [$this->ana->id]])
        ->assertRedirect("/availability/{$poll->id}")->assertSessionHas('error', StaleAvailabilityOption::MESSAGE);
    $this->post("/availability/{$poll->id}/convert", ['option' => $key, 'name' => 'x', 'player_ids' => [$stranger->id]])->assertSessionHasErrors('player_ids');

    // Ya empezada, la opción deja de estar entre las vigentes.
    Carbon::setTestNow($poll->windows()->first()->starts_at->addMinutes(30));
    $this->post("/availability/{$poll->id}/convert", ['option' => $key, 'name' => 'x', 'player_ids' => [$this->ana->id]])
        ->assertSessionHas('error', StaleAvailabilityOption::MESSAGE);

    expect(Meetup::count())->toBe(0);
});

it('never picks another option when the reviewed one is gone, in the summary or on converting', function () {
    $poll = ($this->create)();
    [$ana, $bea] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea)];
    ($this->answer)($poll, $ana, [[0, 0, 6]]); // viernes 18–21
    ($this->answer)($poll, $bea, [[0, 2, 8]]); // viernes 19–22
    $this->actingAs($this->owner);

    $reviewed = collect($this->get("/availability/{$poll->id}")->viewData('page')['props']['options'])->firstWhere('time_label', '19:00–21:00');
    $this->get("/availability/{$poll->id}/convert?opcion={$reviewed['key']}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('option.key', $reviewed['key']));

    // Bea cambia entre el resumen y «Crear»: ya no está de 19 a 21.
    ($this->answer)($poll, $bea->fresh(), [[0, 4, 8]]); // viernes 20–22

    // El resumen no sustituye la opción por otra: pide elegir de nuevo.
    $this->get("/availability/{$poll->id}/convert?opcion={$reviewed['key']}")
        ->assertRedirect("/availability/{$poll->id}")->assertSessionHas('error', StaleAvailabilityOption::MESSAGE);

    // Y crear con lo revisado tampoco cuela, aunque el día y la hora de inicio sigan existiendo.
    $this->post("/availability/{$poll->id}/convert", ['option' => $reviewed['key'], 'name' => 'x', 'player_ids' => [$this->ana->id, $this->bea->id]])
        ->assertRedirect("/availability/{$poll->id}")->assertSessionHas('error', StaleAvailabilityOption::MESSAGE);
    expect(Meetup::count())->toBe(0)->and($poll->fresh()->status)->toBe('open');

    // Sin opción pedida, el resumen propone la mejor actual; con ella sí se crea.
    $current = $this->get("/availability/{$poll->id}/convert")->viewData('page')['props']['option'];
    expect($current['time_label'])->toBe('20:00–21:00');
    $this->post("/availability/{$poll->id}/convert", ['option' => $current['key'], 'name' => 'x', 'player_ids' => [$this->ana->id, $this->bea->id]])
        ->assertRedirect();
    expect(Meetup::count())->toBe(1);
});

it('does not reveal who is in an option through its key or any other guest prop', function () {
    $poll = ($this->create)();
    [$ana, $bea, $carlos] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea), ($this->participant)($poll, $this->carlos)];
    ($this->answer)($poll, $bea, [[0, 0, 6]]);
    ($this->answer)($poll, $carlos, [[0, 2, 6, 'maybe']]);
    ($this->answer)($poll, $ana, [[0, 2, 8]]);

    $props = $this->get(($this->guestUrl)($poll, $ana))->viewData('page')['props'];
    expect($props['options'])->not->toBeEmpty();

    foreach ($props['options'] as $option) {
        // Solo números y horas; la clave es opaca.
        expect(array_keys($option))->not->toContain('yes', 'maybe', 'no', 'pending')
            ->and($option['key'])->toMatch('/^[A-Za-z0-9_-]{22}$/');
    }

    // Ni nombres ni jugadores de los demás en nada de lo que recibe Ana (el de
    // quien organiza sí se muestra: «Olga busca fecha»).
    $json = json_encode($props);
    foreach ($poll->participants()->where('id', '!=', $ana->id)->get() as $other) {
        if ($other->player_id !== null) {
            expect($json)->not->toMatch('/"player_id":'.$other->player_id.'[,}]/');
        }
        if (! $other->is_organizer) {
            expect($json)->not->toContain($other->display_name);
        }
    }
    expect($props['me']['id'])->toBe($ana->id)
        ->and(array_keys($props))->not->toContain('participants');

    // La clave cambia si cambia quién está, aunque el intervalo sea el mismo.
    $before = collect($props['options'])->firstWhere('time_label', '19:00–21:00')['key'];
    ($this->answer)($poll, $carlos->fresh(), [[0, 2, 6]]); // Carlos pasa a «puede»
    $after = collect($this->get(($this->guestUrl)($poll, $ana))->viewData('page')['props']['options'])->firstWhere('time_label', '19:00–21:00')['key'];
    expect($after)->not->toBe($before);
});

it('keeps the intermediate combination: A sure and B maybe from 19 to 21', function () {
    $poll = ($this->create)();
    [$ana, $bea] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea)];
    ($this->answer)($poll, $ana, [[0, 0, 6], [0, 6, 8, 'maybe']]); // viernes: puede 18–21, quizá 21–22
    ($this->answer)($poll, $bea, [[0, 2, 8, 'maybe']]);            // viernes: quizá 19–22

    $options = collect($this->actingAs($this->owner)->get("/availability/{$poll->id}")->viewData('page')['props']['options'])
        ->map(fn ($o) => $o['time_label'].' yes['.implode(',', $o['yes']).'] maybe['.implode(',', $o['maybe']).']');

    expect($options->all())->toContain(
        "19:00–21:00 yes[{$ana->id}] maybe[{$bea->id}]",
        "18:00–21:00 yes[{$ana->id}] maybe[]",
        "19:00–22:00 yes[] maybe[{$ana->id},{$bea->id}]",
    );
});

it('does not light up days where nobody overlaps the minimum duration', function () {
    $poll = ($this->create)(['min_duration_minutes' => 180]);
    [$ana, $bea, $carlos] = [($this->participant)($poll, $this->ana), ($this->participant)($poll, $this->bea), ($this->participant)($poll, $this->carlos)];
    // Viernes: los tres, pero juntos solo una hora. Sábado: dos, cuatro horas.
    ($this->answer)($poll, $ana, [[0, 0, 4], [1, 2, 10]]);
    ($this->answer)($poll, $bea, [[0, 2, 6], [1, 2, 10]]);
    ($this->answer)($poll, $carlos, [[0, 2, 4]]);

    $this->actingAs($this->owner)->get("/availability/{$poll->id}")->assertInertia(fn (Assert $page) => $page
        ->where('heat.0.level', 0)
        ->where('heat.0.best_yes', 0)
        ->where('heat.0.too_short', true)
        ->where('heat.1.best_yes', 2)
        ->where('heat.1.too_short', false)
        ->where('options.0.short_day', 'Sáb. 16 ene.')
        ->where('poll.min_duration_minutes', 180));

    // El invitado ve lo mismo, y la duración para explicarlo.
    $this->get(($this->guestUrl)($poll, $ana))->assertInertia(fn (Assert $page) => $page
        ->where('heat.0.too_short', true)
        ->where('heat.0.level', 0)
        ->where('poll.min_duration_minutes', 180));
});

it('uses a fixed submission key so CreateMeetup cannot duplicate either', function () {
    $poll = ($this->create)();

    expect(ConvertAvailabilityToMeetup::submissionKey($poll))->toBe(ConvertAvailabilityToMeetup::submissionKey($poll->fresh()))
        ->and(Str::isUuid(ConvertAvailabilityToMeetup::submissionKey($poll)))->toBeTrue();
});

it('shows pending polls on Inicio and Sesiones for the organizer and for a friend with an account', function () {
    $poll = ($this->create)(['responses_close_at' => '2027-01-14T20:00']);
    $friend = User::factory()->create(['profile_player_id' => $this->ana->id, 'email_verified_at' => now()]);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('availability.organizing.0.id', $poll->id)
        ->where('availability.organizing.0.self_pending', true)
        ->where('availability.organizing.0.total', 4));
    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page->where('availability.organizing.0.id', $poll->id));

    $this->actingAs($friend)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('availability.invited.0.id', $poll->id)
        ->where('availability.invited.0.pending', true)
        ->where('availability.invited.0.organizer', 'Olga')
        ->where('availability.organizing', []));

    // Desde Inicio, a su enlace personal.
    $ana = ($this->participant)($poll, $this->ana);
    $this->actingAs($friend)->get("/group/availability/{$poll->id}")->assertRedirect(AvailabilityPersonalLink::url($poll, $ana));

    // Otra cuenta sin ese jugador no entra por ahí.
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get("/group/availability/{$poll->id}")->assertForbidden();

    // Convertida, deja de estar pendiente y pasa al historial de los dos.
    $poll->forceFill(['status' => 'converted', 'converted_at' => now()])->save();
    $this->actingAs($friend)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('availability.invited', []));
    $this->actingAs($friend)->get('/availability')->assertInertia(fn (Assert $page) => $page
        ->component('availability/index')
        ->where('history.0.id', $poll->id)
        ->where('history.0.status', 'converted')
        ->where('history.0.organizer', 'Olga'));
});

it('keeps Inicio compact but lists every poll and its history on the polls page', function () {
    $polls = collect(range(1, 8))->map(fn () => ($this->create)());
    $converted = ($this->create)();
    $converted->forceFill(['status' => 'converted', 'converted_at' => now()])->save();
    $cancelled = ($this->create)();
    $cancelled->forceFill(['status' => 'cancelled'])->save();
    $past = ($this->create)(['days' => [['date' => '2027-01-11', 'start' => '18:00', 'end' => '22:00']]]);
    $stranger = User::factory()->create();

    $this->actingAs($this->owner);
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('availability.organizing', AvailabilityPollList::HOME_ORGANIZING)
        ->where('availability.more', 3)
        ->where('availability.all_url', '/availability'));
    $this->get('/meetups')->assertInertia(fn (Assert $page) => $page->where('availability.more', 3)->where('availability.any', true));

    // Pasa el último día de la consulta: ya no está pendiente.
    Carbon::setTestNow(Carbon::parse('2027-01-11 23:00', 'Europe/Madrid'));

    $this->get('/availability')->assertInertia(fn (Assert $page) => $page
        ->component('availability/index')
        ->has('organizing', 8)
        ->has('history', 3)
        ->where('history', fn ($history) => collect($history)->pluck('status', 'id')->sortKeys()->all() === collect([
            $converted->id => 'converted',
            $cancelled->id => 'cancelled',
            $past->id => 'closed',
        ])->sortKeys()->all()));

    // Cada cuenta ve solo las suyas.
    $this->actingAs($stranger)->get('/availability')->assertInertia(fn (Assert $page) => $page
        ->where('organizing', [])->where('invited', [])->where('history', []));
    $this->actingAs($stranger)->get('/meetups')->assertInertia(fn (Assert $page) => $page->where('availability.any', false));
});

it('notifies the organizer when a guest answers, not when he marks it himself', function () {
    config(['services.webpush.public_key' => 'public', 'services.webpush.private_key' => 'private']);
    Queue::fake();
    $poll = ($this->create)();
    $me = AvailabilityParticipant::query()->where('availability_poll_id', $poll->id)->where('is_organizer', true)->first();
    PushSubscription::create([
        'user_id' => $this->owner->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/x',
        'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/x'),
        'public_key' => 'k',
        'auth_token' => 't',
    ]);

    ($this->answer)($poll, ($this->participant)($poll, $this->ana), [[0, 0, 4]]);
    Queue::assertPushed(SendAccountPush::class, 1);

    $this->actingAs($this->owner)->put("/availability/{$poll->id}/participants/{$me->id}", ['ranges' => [['window' => $poll->windows()->first()->id, 'from' => 0, 'to' => 2, 'state' => 'yes']], 'unavailable' => false, 'version' => 0, 'revision' => 1]);
    Queue::assertPushed(SendAccountPush::class, 1);
});

it('cancels and deletes only its own polls, keeping the meetups flow untouched', function () {
    $poll = ($this->create)();
    $this->actingAs($this->owner)->patch("/availability/{$poll->id}/cancel")->assertRedirect();
    auth()->logout();
    $this->get(($this->guestUrl)($poll, ($this->participant)($poll, $this->ana)))->assertNotFound();

    $this->actingAs($this->owner)->delete("/availability/{$poll->id}")->assertRedirect('/meetups');
    expect(AvailabilityPoll::count())->toBe(0)
        ->and(AvailabilityParticipant::count())->toBe(0);

    // El formulario de siempre sigue igual.
    $this->get('/meetups/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('meetups/create'));
});

it('treats a poll without deadline as finished once every day has ended, following the real links', function () {
    $poll = ($this->create)(); // sin plazo; último día: sábado 16, 17:00–01:00
    $friend = User::factory()->create(['profile_player_id' => $this->ana->id, 'email_verified_at' => now()]);
    $ana = ($this->participant)($poll, $this->ana);
    ($this->answer)($poll, $ana, [[0, 0, 4]])->assertRedirect();
    $follow = function (string $url) {
        $response = $this->get($url);

        return $response->isRedirect() ? $this->get($response->headers->get('Location')) : $response;
    };

    // Mientras quedan franjas, pendiente para los dos y desde Inicio se responde.
    $home = $this->actingAs($friend)->get('/dashboard')->viewData('page')['props']['availability'];
    expect($home['invited'][0]['id'])->toBe($poll->id);
    $follow($home['invited'][0]['url'])->assertInertia(fn (Assert $page) => $page
        ->component('availability/guest')->where('poll.accepts_responses', true));

    // Acaba la última franja (cruza la medianoche): sin plazo, termina igual.
    Carbon::setTestNow(Carbon::parse('2027-01-17 01:00', 'Europe/Madrid'));
    expect($poll->fresh()->acceptsResponses())->toBeFalse()
        ->and($poll->fresh()->effectiveStatus())->toBe('closed')
        ->and(AvailabilityPoll::query()->acceptingResponses()->whereKey($poll->id)->exists())->toBeFalse();

    // Amigo: fuera de Inicio, al historial; su enlace se abre en modo lectura.
    $this->actingAs($friend)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('availability.invited', []));
    $history = $this->actingAs($friend)->get('/availability')->viewData('page')['props'];
    expect($history['invited'])->toBe([])
        ->and($history['history'][0])->toMatchArray(['id' => $poll->id, 'status' => 'closed']);
    $follow($history['history'][0]['url'])->assertInertia(fn (Assert $page) => $page
        ->component('availability/guest')
        ->where('poll.accepts_responses', false)
        ->where('poll.finished', true)
        ->where('poll.status', 'closed'));

    // Y no admite respuestas, ni del invitado ni del organizador por él.
    ($this->answer)($poll, $ana, [[1, 0, 4]])->assertSessionHasErrors('closed');
    $this->actingAs($this->owner);
    $poll->refresh();
    $this->put("/availability/{$poll->id}/participants/{$ana->id}", [
        'ranges' => [], 'unavailable' => true, 'version' => $ana->fresh()->version, 'revision' => $poll->revision,
    ])->assertSessionHasErrors('closed');
    expect($ana->fresh()->unavailable)->toBeFalse();

    // Organizador: fuera de Inicio y Sesiones, en el historial, sin «Reabrir».
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('availability.organizing', []));
    $this->get('/meetups')->assertInertia(fn (Assert $page) => $page->where('availability.organizing', [])->where('availability.any', true));
    $own = $this->get('/availability')->viewData('page')['props'];
    expect($own['organizing'])->toBe([])->and($own['history'][0])->toMatchArray(['id' => $poll->id, 'status' => 'closed']);
    $follow($own['history'][0]['url'])->assertInertia(fn (Assert $page) => $page
        ->component('availability/show')
        ->where('poll.accepts_responses', false)
        ->where('poll.finished', true)
        ->where('options', []));
    $this->patch("/availability/{$poll->id}/close")->assertSessionHasErrors('status');
    $this->patch("/availability/{$poll->id}/reopen")->assertSessionHasErrors('status');
    expect($poll->fresh()->status)->toBe('open');
});

it('opens a converted poll read-only for a friend from the history, never a cancelled one or someone else\'s', function () {
    $poll = ($this->create)();
    $friend = User::factory()->create(['profile_player_id' => $this->ana->id, 'email_verified_at' => now()]);
    ($this->answer)($poll, ($this->participant)($poll, $this->ana), [[0, 0, 4]]);
    ($this->answer)($poll, ($this->participant)($poll, $this->bea), [[0, 0, 4]]);
    $this->actingAs($this->owner);
    $key = $this->get("/availability/{$poll->id}/convert")->viewData('page')['props']['option']['key'];
    $this->post("/availability/{$poll->id}/convert", ['option' => $key, 'name' => 'x', 'player_ids' => [$this->ana->id, $this->bea->id]])->assertRedirect();
    expect($poll->fresh()->status)->toBe('converted');

    $item = collect($this->actingAs($friend)->get('/availability')->viewData('page')['props']['history'])->firstWhere('id', $poll->id);
    expect($item)->toMatchArray(['status' => 'converted', 'url' => "/group/availability/{$poll->id}"]);

    $redirect = $this->get($item['url'])->assertRedirect();
    $this->get($redirect->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
        ->component('availability/guest')
        ->where('meetupScheduled', true)
        ->where('poll.status', 'converted')
        ->where('poll.accepts_responses', false));
    ($this->answer)($poll, ($this->participant)($poll, $this->ana), [[1, 0, 4]])->assertSessionHasErrors('closed');

    // Las mismas restricciones: otra cuenta no entra y una cancelada no se abre.
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get($item['url'])->assertForbidden();
    $cancelled = ($this->create)();
    $cancelled->forceFill(['status' => 'cancelled'])->save();
    $this->actingAs($friend)->get("/group/availability/{$cancelled->id}")->assertNotFound();
    expect(collect($this->get('/availability')->viewData('page')['props']['history'])->pluck('id'))->not->toContain($cancelled->id);
});
