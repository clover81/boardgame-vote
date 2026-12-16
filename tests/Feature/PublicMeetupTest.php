<?php

use App\Models\Meetup;
use App\Models\User;
use App\Support\MeetupPersonalLink;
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
        'display_name' => 'Invitado de prueba', 'color' => 'yellow',
    ]);
    $this->other = $this->meetup->invitations()->create([
        'display_name' => 'Otro invitado secreto',
    ]);
    $this->token = $this->meetup->public_token;
    $this->credential = MeetupPersonalLink::credential($this->meetup, $this->guest);
    $this->url = MeetupPersonalLink::url($this->meetup, $this->guest);
    $this->respondUrl = route('meetups.public.guest.respond', [
        $this->token, $this->guest->id, $this->credential,
    ]);
    $this->commonUrl = route('meetups.public.show', $this->token);
    $this->answers = [
        'first_game' => 'yes', 'second_game' => 'maybe', 'dinner' => 'yes',
        'comment' => 'Comentario privado',
    ];
});

test('la invitacion personal es accesible sin cuenta y solo muestra al destinatario', function () {
    $this->get($this->url)->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDontSee('Otro invitado secreto')
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('meetup.accepting_responses', true)
            ->where('ownResponse.id', $this->guest->id)
            ->where('ownResponse.display_name', 'Invitado de prueba')
            ->where('hasResponded', false)
            ->where('personalLink', $this->url)
            ->missing('guests')->missing('ownResponse.response_token_hash'));
});

test('el enlace comun no muestra invitados ni permite responder incluso con una sesion antigua', function () {
    $this->withSession(['meetup_response_tokens.'.$this->meetup->id => $this->credential])
        ->get($this->commonUrl)->assertOk()
        ->assertDontSee('Otro invitado secreto')
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/access')->missing('guests')->missing('ownResponse')->missing('meetup'));
    $this->post(route('meetups.public.respond', $this->token), [
        ...$this->answers, 'invitation_id' => $this->guest->id,
    ])->assertForbidden();
    expect($this->guest->fresh()->responded_at)->toBeNull();
});

test('los borradores no tienen acceso publico', function () {
    $this->meetup->update(['status' => 'draft']);
    $this->get($this->url)->assertNotFound();
    $this->get($this->commonUrl)->assertNotFound();
});

test('el invitado puede responder y modificar con el mismo enlace sin sesion previa', function () {
    $this->post($this->respondUrl, $this->answers)->assertRedirect($this->url)->assertSessionHasNoErrors();
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('hasResponded', true)->where('ownResponse.comment', 'Comentario privado')
        ->where('personalLink', $this->url));
    $this->post($this->respondUrl, [...$this->answers, 'first_game' => 'no'])
        ->assertRedirect($this->url)->assertSessionHasNoErrors();
    expect($this->guest->fresh()->first_game)->toBe('no')
        ->and(MeetupPersonalLink::url($this->meetup, $this->guest->fresh()))->toBe($this->url);
});

test('cambiar el identificador de la URL no permite suplantar otro invitado', function () {
    $params = [$this->token, $this->other->id, $this->credential];
    $this->get(route('meetups.public.guest', $params))->assertNotFound();
    $this->post(route('meetups.public.guest.respond', $params), $this->answers)->assertNotFound();
    $this->get(route('meetups.public.guest.calendar', $params))->assertNotFound();
    expect($this->other->fresh()->responded_at)->toBeNull();
});

test('enviar un identificador ajeno en el formulario no permite suplantar', function () {
    $this->from($this->url)->post($this->respondUrl, [
        ...$this->answers, 'invitation_id' => $this->other->id,
    ])->assertSessionHasErrors('invitation_id');
    expect($this->other->fresh()->responded_at)->toBeNull()
        ->and($this->guest->fresh()->responded_at)->toBeNull();
});

test('dos enlaces diferentes funcionan incluso en el mismo navegador', function () {
    $otherUrl = MeetupPersonalLink::url($this->meetup, $this->other);
    $this->post($this->respondUrl, $this->answers)->assertSessionHasNoErrors();
    $this->get($otherUrl)->assertDontSee('Comentario privado')->assertInertia(fn (Assert $page) => $page
        ->where('ownResponse.id', $this->other->id)->where('hasResponded', false));
    $this->post($otherUrl.'/respond', [...$this->answers, 'comment' => 'Respuesta de otro'])
        ->assertSessionHasNoErrors();
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('ownResponse.comment', 'Comentario privado'));
});

test('una credencial incorrecta no permite consultar ni responder', function () {
    $params = [$this->token, $this->guest->id, str_repeat('0', 64)];
    $this->get(route('meetups.public.guest', $params))->assertNotFound();
    $this->post(route('meetups.public.guest.respond', $params), $this->answers)->assertNotFound();
});

test('un enlace personal anterior se puede convertir sin perder la respuesta', function () {
    $legacy = bin2hex(random_bytes(32));
    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $legacy), 'responded_at' => now(),
        'first_game' => 'yes', 'comment' => 'Mi respuesta',
    ])->save();
    $new = MeetupPersonalLink::url($this->meetup, $this->guest->fresh());
    $this->post(route('meetups.public.recover', $this->token), ['credential' => $legacy])
        ->assertRedirect($new)->assertSessionHasNoErrors();
    $this->get($new)->assertInertia(fn (Assert $page) => $page->where('ownResponse.comment', 'Mi respuesta'));
});

test('una credencial antigua incorrecta no recupera una respuesta', function () {
    $this->from($this->commonUrl)->post(route('meetups.public.recover', $this->token), [
        'credential' => bin2hex(random_bytes(32)),
    ])->assertSessionHasErrors('credential');
});

test('el enlace corto de asistencia abre la invitación personal y depende de su credencial', function () {
    $short = MeetupPersonalLink::shortUrl($this->meetup, $this->guest);

    expect(parse_url($short, PHP_URL_PATH))->toStartWith('/voy/')
        ->and(strlen($short))->toBeLessThan(strlen($this->url));
    $this->get($short)->assertRedirect($this->url)
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('meetups.public.guest.short', [$this->other->id, basename($short)]))->assertNotFound();

    $this->meetup->update(['status' => 'draft']);
    $this->get($short)->assertNotFound();
});

test('regenerar el enlace invalida lectura escritura y calendario anteriores sin perder asistencia', function () {
    $short = MeetupPersonalLink::shortUrl($this->meetup, $this->guest);
    $this->post($this->respondUrl, $this->answers)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('meetups.guests.recovery', [$this->meetup, $this->guest->id]))
        ->assertSessionHasNoErrors();
    $new = MeetupPersonalLink::url($this->meetup, $this->guest->fresh());
    expect($new)->not->toBe($this->url);
    $this->get($this->url)->assertNotFound();
    $this->post($this->respondUrl, $this->answers)->assertNotFound();
    $this->get($this->url.'/calendar')->assertNotFound();
    $this->get($short)->assertNotFound();
    $this->get(MeetupPersonalLink::shortUrl($this->meetup, $this->guest->fresh()))->assertRedirect($new);
    $this->get($new)->assertInertia(fn (Assert $page) => $page
        ->where('ownResponse.comment', 'Comentario privado')->where('hasResponded', true));
});

test('otra cuenta no puede abrir ni cerrar una partida', function () {
    $this->actingAs(User::factory()->create())->patch(route('meetups.close', $this->meetup))->assertForbidden();
    $this->meetup->update(['status' => 'draft']);
    $this->patch(route('meetups.open', $this->meetup))->assertForbidden();
});

test('el organizador puede abrir y cerrar las confirmaciones', function () {
    $this->meetup->update(['status' => 'draft']);
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertSessionHasNoErrors();
    expect($this->meetup->fresh()->status)->toBe('open');
    $this->patch(route('meetups.close', $this->meetup))->assertSessionHasNoErrors();
    expect($this->meetup->fresh()->status)->toBe('closed');
});

test('una partida cerrada no recibe nuevas respuestas', function () {
    $this->meetup->update(['status' => 'closed']);
    $this->post($this->respondUrl, $this->answers)->assertRedirect($this->url);
    expect($this->guest->fresh()->responded_at)->toBeNull();
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('meetup.accepting_responses', false));
});

test('una invitacion retirada no puede volver a consultarse ni responderse', function () {
    $this->guest->delete();
    $this->get($this->url)->assertNotFound();
    $this->post($this->respondUrl, $this->answers)->assertNotFound();
    expect($this->other->fresh()->responded_at)->toBeNull();
});

test('el organizador recibe enlaces diferentes y estables para todos los invitados', function () {
    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('invitations', 2)
            ->where('invitations.0.personal_url', $this->url)
            ->where('invitations.1.personal_url', MeetupPersonalLink::url($this->meetup, $this->other))
            ->missing('meetup.public_url')->missing('invitations.0.response_token_hash'));
    $this->actingAs(User::factory()->create())->get(route('meetups.show', $this->meetup))->assertForbidden();
});

test('una pestaña antigua no sobrescribe la asistencia ni el comentario actuales', function (string $field, string $value) {
    $this->meetup->update(['notify_by_email' => false]);
    $this->post($this->respondUrl, $this->answers)->assertSessionHasNoErrors();
    $version = $this->get($this->url)->inertiaProps('responseVersion');
    $this->guest->fresh()->update([$field => $value]);
    $data = [...$this->answers, 'dinner' => 'no', 'response_version' => $version];

    $this->from($this->url)->withHeader('X-Inertia', 'true')->post($this->respondUrl, $data)
        ->assertSessionHasErrors('response_version');
    expect($this->guest->fresh()->getAttribute($field))->toBe($value)
        ->and($this->guest->fresh()->dinner)->toBe('yes');

    $this->flushHeaders();
    $current = $this->get($this->url)->inertiaProps('responseVersion');
    $this->post($this->respondUrl, [...$data, $field => $value, 'response_version' => $current])
        ->assertSessionHasNoErrors();
    expect($this->guest->fresh()->dinner)->toBe('no');
})->with([['first_game', 'no'], ['comment', 'Ahora llego más tarde']]);

test('repetir una confirmación idéntica con la versión inicial conserva la hora', function () {
    $this->meetup->update(['notify_by_email' => false]);
    $data = [...$this->answers, 'response_version' => $this->get($this->url)->inertiaProps('responseVersion')];
    $this->post($this->respondUrl, $data)->assertSessionHasNoErrors();
    $first = $this->guest->fresh()->responded_at;
    $this->travel(2)->minutes();
    $this->post($this->respondUrl, $data)->assertSessionHasNoErrors();
    expect($this->guest->fresh()->responded_at->equalTo($first))->toBeTrue();
});

test('la asistencia exige revisar los cambios de horario y actividades', function (bool $extra) {
    $this->meetup->update(['has_dinner' => false, 'notify_by_email' => false]);
    $version = $this->get($this->url)->inertiaProps('responseVersion');
    $this->meetup->update($extra ? ['has_dinner' => true] : ['first_game_time' => '19:30']);
    $data = $this->answers;
    unset($data['dinner']);
    $this->from($this->url)->post($this->respondUrl, [...$data, 'response_version' => $version])
        ->assertSessionHasErrors('response_version');
    expect($this->guest->fresh()->responded_at)->toBeNull();
})->with([false, true]);

test('una confirmación de Inertia sin versión exige actualizar la invitación', function () {
    $this->from($this->url)->withHeader('X-Inertia', 'true')->post($this->respondUrl, $this->answers)
        ->assertSessionHasErrors('response_version');
    expect($this->guest->fresh()->hasResponded())->toBeFalse();
});
