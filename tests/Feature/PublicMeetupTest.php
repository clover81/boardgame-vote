<?php

use App\Models\Meetup;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
        'has_dinner' => true,
    ]);

    $this->guest = $this->meetup->invitations()->create([
        'display_name' => 'Invitado de prueba',
        'color' => 'yellow',
    ]);

    $this->token = $this->meetup->public_token;

    $this->url = route('meetups.public.show', $this->token);
    $this->respondUrl = route('meetups.public.respond', $this->token);

    $this->credential = bin2hex(random_bytes(32));
    $this->sessionKey = 'meetup_response_tokens.'.$this->meetup->id;

    $this->answers = [
        'invitation_id' => $this->guest->id,
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'comment' => 'Comentario privado',
    ];
});

test('la invitacion abierta es accesible sin cuenta', function () {
    $this->get($this->url)
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('meetup.accepting_responses', true)
            ->has('guests', 1)
            ->where('ownResponse', null)
            ->where('personalLink', null)
            ->missing('guests.0.comment')
            ->missing('guests.0.response_token_hash')
        );
});

test('los borradores no tienen acceso publico', function () {
    $this->meetup->update(['status' => 'draft']);

    $this->get($this->url)->assertNotFound();
});

test('un invitado puede responder desde su sesion', function () {
    $this->withSession([
        $this->sessionKey => $this->credential,
    ])->post($this->respondUrl, $this->answers)
        ->assertRedirect($this->url)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->guest->id,
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'comment' => 'Comentario privado',
    ]);

    $this->get($this->url)
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownResponse.comment', 'Comentario privado')
            ->where('personalLink', $this->url.'#respuesta='.$this->credential)
            ->has('guests', 0)
        );
});

test('las respuestas de otros invitados no son visibles', function () {
    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $this->credential),
        'responded_at' => now(),
        'first_game' => 'yes',
        'comment' => 'Comentario secreto',
    ])->save();

    $this->withSession([
        $this->sessionKey => bin2hex(random_bytes(32)),
    ])->get($this->url)
        ->assertOk()
        ->assertDontSee('Comentario secreto')
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownResponse', null)
            ->where('personalLink', null)
            ->missing('guests.0.responded_at')
            ->missing('guests.0.first_game')
        );
});

test('otra sesion no puede modificar una respuesta guardada', function () {
    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $this->credential),
        'responded_at' => now(),
        'first_game' => 'yes',
    ])->save();

    $this->withSession([
        $this->sessionKey => bin2hex(random_bytes(32)),
    ])->post($this->respondUrl, [
        ...$this->answers,
        'first_game' => 'no',
    ])->assertSessionHasErrors('invitation_id');

    expect($this->guest->fresh()->first_game)->toBe('yes');
});

test('no se puede guardar sin credencial de sesion', function () {
    $this->post($this->respondUrl, $this->answers)
        ->assertSessionHasErrors('invitation_id');

    expect($this->guest->fresh()->responded_at)->toBeNull();
});

test('un enlace personal permite recuperar la respuesta', function () {
    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $this->credential),
        'responded_at' => now(),
        'first_game' => 'yes',
        'comment' => 'Mi respuesta',
    ])->save();

    $this->post(route('meetups.public.recover', $this->token), [
        'credential' => $this->credential,
    ])->assertRedirect($this->url)
        ->assertSessionHas($this->sessionKey, $this->credential);

    $this->get($this->url)
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownResponse.comment', 'Mi respuesta')
        );
});

test('una credencial incorrecta no recupera una respuesta', function () {
    $this->post(route('meetups.public.recover', $this->token), [
        'credential' => bin2hex(random_bytes(32)),
    ])->assertSessionHasErrors('credential');
});

test('otra cuenta no puede abrir ni cerrar una partida', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('meetups.close', $this->meetup))
        ->assertForbidden();

    $this->meetup->update(['status' => 'draft']);

    $this->patch(route('meetups.open', $this->meetup))
        ->assertForbidden();
});

test('el organizador puede abrir y cerrar las confirmaciones', function () {
    $this->meetup->update(['status' => 'draft']);

    $this->actingAs($this->owner)
        ->patch(route('meetups.open', $this->meetup))
        ->assertSessionHasNoErrors();

    expect($this->meetup->fresh()->status)->toBe('open');

    $this->patch(route('meetups.close', $this->meetup))
        ->assertSessionHasNoErrors();

    expect($this->meetup->fresh()->status)->toBe('closed');
});

test('una partida cerrada no recibe nuevas respuestas', function () {
    $this->meetup->update(['status' => 'closed']);

    $this->withSession([
        $this->sessionKey => $this->credential,
    ])->post($this->respondUrl, $this->answers)
        ->assertRedirect($this->url);

    expect($this->guest->fresh()->responded_at)->toBeNull();
});


test('una sesion revocada no puede reclamar la respuesta de otro invitado', function () {
    $other = $this->meetup->invitations()->create([
        'display_name' => 'Otro invitado pendiente',
    ]);

    $this->withSession([
        $this->sessionKey => $this->credential,
    ])->post($this->respondUrl, $this->answers)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('meetup_claimed_invitations.'.$this->meetup->id, $this->guest->id);

    // Simular la renovación del enlace por el organizador en otro navegador.
    $newCredential = bin2hex(random_bytes(32));
    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $newCredential),
    ])->save();

    $this->get($this->url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accessRevoked', true)
            ->where('ownResponse', null)
            ->where('personalLink', null)
            ->has('guests', 0)
        );

    $this->from($this->url)->post($this->respondUrl, [
        ...$this->answers,
        'invitation_id' => $other->id,
    ])->assertSessionHasErrors('invitation_id');

    expect($other->fresh()->responded_at)->toBeNull();

    $this->from($this->url)->post($this->respondUrl, $this->answers)
        ->assertSessionHasErrors('invitation_id');

    $this->post(route('meetups.public.recover', $this->token), [
        'credential' => $newCredential,
    ])->assertRedirect($this->url)->assertSessionHasNoErrors();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('accessRevoked', false)
        ->where('ownResponse.id', $this->guest->id)
    );
});

test('una invitacion retirada mientras se rellenaba el formulario muestra un error recuperable', function () {
    $this->guest->delete();

    $this->withSession([
        $this->sessionKey => $this->credential,
    ])->from($this->url)->post($this->respondUrl, $this->answers)
        ->assertRedirect($this->url)
        ->assertSessionHasErrors('invitation_id');

    $this->assertDatabaseCount('meetup_invitations', 0);
});
