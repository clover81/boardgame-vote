<?php

use App\Models\Meetup;
use App\Models\User;
use App\Notifications\MeetupResponseReceived;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Partida de pruebas',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
        'has_dinner' => true,
        'notify_by_email' => true,
    ]);

    $this->guest = $this->meetup->invitations()->create([
        'display_name' => 'Invitado',
    ]);

    $this->updateUrl = route('meetups.guests.update', [
        $this->meetup,
        $this->guest->id,
    ]);

    $this->recoveryUrl = route('meetups.guests.recovery', [
        $this->meetup,
        $this->guest->id,
    ]);

    $this->answers = [
        'first_game' => 'yes',
        'second_game' => 'no',
        'dinner' => 'yes',
        'comment' => 'Confirmado por telefono.',
    ];
});

test('el organizador puede registrar asistencia manualmente sin recibir correo', function () {
    config(['mail.meetup_notifications' => true, 'mail.default' => 'smtp']);

    Notification::fake();

    $this->actingAs($this->owner)
        ->patch($this->updateUrl, $this->answers)
        ->assertSessionHasNoErrors();

    expect($this->guest->fresh()->hasResponded())->toBeTrue();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->guest->id,
        'first_game' => 'yes',
        'second_game' => 'no',
        'dinner' => 'yes',
        'comment' => 'Confirmado por telefono.',
    ]);

    Notification::assertNotSentTo(
        $this->owner,
        MeetupResponseReceived::class
    );
});

test('una correccion manual conserva la credencial del invitado', function () {
    $hash = hash('sha256', bin2hex(random_bytes(32)));

    $this->guest->forceFill([
        'response_token_hash' => $hash,
        'responded_at' => now(),
        'first_game' => 'maybe',
    ])->save();

    $this->actingAs($this->owner)
        ->patch($this->updateUrl, $this->answers)
        ->assertSessionHasNoErrors();

    expect($this->guest->fresh()->response_token_hash)->toBe($hash)
        ->and($this->guest->fresh()->first_game)->toBe('yes');
});

test('otra cuenta no puede editar asistencia ni generar enlaces', function () {
    $this->actingAs(User::factory()->create())
        ->patch($this->updateUrl, $this->answers)
        ->assertForbidden();

    $this->post($this->recoveryUrl)
        ->assertForbidden();

    expect($this->guest->fresh()->responded_at)->toBeNull();
});

test('un invitado ajeno a la partida no puede modificarse', function () {
    $other = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Otra partida',
        'starts_on' => $this->meetup->starts_on,
    ]);

    $guest = $other->invitations()->create([
        'display_name' => 'Otro invitado',
    ]);

    $this->actingAs($this->owner)
        ->patch(route('meetups.guests.update', [
            $this->meetup,
            $guest->id,
        ]), $this->answers)
        ->assertNotFound();

    expect($guest->fresh()->responded_at)->toBeNull();
});

test('se puede generar un enlace para una respuesta manual', function () {
    $this->actingAs($this->owner)
        ->patch($this->updateUrl, $this->answers);

    $this->post($this->recoveryUrl)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('meetup_recovery');

    $recovery = session('meetup_recovery');

    expect($recovery['url'])->toBe(MeetupPersonalLink::url($this->meetup, $this->guest->fresh()))
        ->and($this->guest->fresh()->response_token_hash)->not->toBeNull();

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('recoveryLink.invitation_id', $this->guest->id)
            ->where('recoveryLink.url', $recovery['url'])
        );
});

test('regenerar el acceso invalida el enlace anterior sin perder la respuesta', function () {
    $credential = bin2hex(random_bytes(32));

    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $credential),
        'responded_at' => now(),
        'first_game' => 'yes',
        'comment' => 'Mi comentario original',
    ])->save();

    $this->actingAs($this->owner)
        ->post($this->recoveryUrl)
        ->assertSessionHasNoErrors();

    $guest = $this->guest->fresh();

    expect($guest->response_token_hash)
        ->not->toBe(hash('sha256', $credential))
        ->and($guest->first_game)->toBe('yes')
        ->and($guest->comment)->toBe('Mi comentario original');

    $this->post(route(
        'meetups.public.recover',
        $this->meetup->public_token
    ), ['credential' => $credential])
        ->assertSessionHasErrors('credential');
});

test('se puede regenerar el enlace personal antes de responder', function () {
    $old = MeetupPersonalLink::url($this->meetup, $this->guest);
    $this->actingAs($this->owner)
        ->post($this->recoveryUrl)
        ->assertSessionHasNoErrors();

    expect(MeetupPersonalLink::url($this->meetup, $this->guest->fresh()))->not->toBe($old)
        ->and($this->guest->fresh()->responded_at)->toBeNull();
    $this->get($old)->assertNotFound();
});

test('una partida cerrada puede reabrirse si sigue dentro del plazo', function () {
    $this->meetup->update(['status' => 'closed']);

    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.opening_issue', null));

    $this->patch(route('meetups.open', $this->meetup))
        ->assertSessionHasNoErrors();

    expect($this->meetup->fresh()->status)->toBe('open');
});

test('el organizador y el invitado ven que las confirmaciones dejan de admitirse al vencer el plazo', function () {
    $deadline = now()->startOfMinute()->addMinute();
    $this->meetup->update(['response_deadline_at' => $deadline]);

    $this->actingAs($this->owner)
        ->get(route('meetups.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetups.0.id', $this->meetup->id)
            ->where('meetups.0.accepting_responses', true)
        );

    $this->travelTo($deadline);

    $this->get(route('meetups.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetups.0.status', 'open')
            ->where('meetups.0.accepting_responses', false)
        );

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.status', 'open')
            ->where('meetup.accepting_responses', false)
        );

    $this->get(MeetupPersonalLink::url($this->meetup, $this->guest))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.accepting_responses', false)
        );
});

test('el panel anticipa por qué no se pueden abrir las confirmaciones', function (string $status, string $issue) {
    $this->meetup->update(['status' => $status]);

    if ($issue === 'past') {
        $this->meetup->update(['starts_on' => now($this->meetup->timezone)->subDay()->toDateString()]);
    } elseif ($issue === 'expired') {
        $this->meetup->update(['response_deadline_at' => now()->subMinute()]);
    } else {
        $this->guest->delete();
    }

    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.opening_issue', $issue));

    $this->withSession(['_previous.url' => url('/another-tab')])
        ->patch(route('meetups.open', $this->meetup))
        ->assertRedirect(route('meetups.show', $this->meetup))
        ->assertSessionHasErrors('status');

    expect($this->meetup->fresh()->status)->toBe($status);
})->with([
    ['closed', 'past'],
    ['closed', 'expired'],
    ['draft', 'expired'],
    ['draft', 'no_guests'],
]);

test('cancelar conserva la asistencia pero impide nuevas modificaciones', function () {
    $this->actingAs($this->owner)
        ->patch($this->updateUrl, $this->answers);

    $this->patch(route('meetups.cancel', $this->meetup))
        ->assertSessionHasNoErrors();

    expect($this->meetup->fresh()->status)->toBe('cancelled')
        ->and($this->meetup->fresh()->acceptsResponses())->toBeFalse()
        ->and($this->guest->fresh()->first_game)->toBe('yes');

    $this->patch($this->updateUrl, [
        ...$this->answers,
        'first_game' => 'no',
    ])->assertForbidden();

    $this->patch(route('meetups.open', $this->meetup))
        ->assertForbidden();
});

test('otra cuenta no puede cancelar una partida', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('meetups.cancel', $this->meetup))
        ->assertForbidden();

    expect($this->meetup->fresh()->status)->toBe('open');
});

test('una edición antigua del organizador no sustituye la asistencia más reciente', function () {
    $url = route('meetups.show', $this->meetup);
    $version = $this->actingAs($this->owner)->get($url)->inertiaProps('invitations.0.response_version');
    expect($version)->toBeString()->toHaveLength(64);

    $this->from($url)->patch($this->updateUrl, [...$this->answers, 'response_version' => $version])
        ->assertSessionHasNoErrors();

    $correction = [...$this->answers, 'first_game' => 'no', 'comment' => 'No llego al primer turno.'];
    $this->patch($this->updateUrl, [...$correction, 'response_version' => $version])
        ->assertRedirect($url)->assertSessionHasErrors('response_version');
    expect($this->guest->fresh()->first_game)->toBe('yes')
        ->and($this->guest->fresh()->comment)->toBe($this->answers['comment']);

    $current = $this->get($url)->inertiaProps('invitations.0.response_version');
    $this->patch($this->updateUrl, [...$correction, 'response_version' => $current])
        ->assertSessionHasNoErrors();
    expect($this->guest->fresh()->first_game)->toBe('no')
        ->and($this->guest->fresh()->comment)->toBe($correction['comment']);
});

test('el editor del organizador necesita la versión de la asistencia y del horario', function () {
    $version = $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->inertiaProps('invitations.0.response_version');
    $this->withHeader('X-Inertia', 'true')->patch($this->updateUrl, $this->answers)
        ->assertSessionHasErrors('response_version');

    $this->meetup->update(['starts_on' => now('Europe/Madrid')->addDays(5)->toDateString()]);
    $this->patch($this->updateUrl, [...$this->answers, 'response_version' => $version])
        ->assertSessionHasErrors('response_version');
    expect($this->guest->fresh()->responded_at)->toBeNull();
});
