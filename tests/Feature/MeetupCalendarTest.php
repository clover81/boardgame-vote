<?php

use App\Models\Meetup;
use App\Models\User;
use App\Support\MeetupPersonalLink;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => '2026-12-05',
        'timezone' => 'Europe/Madrid',
        'first_game_time' => '17:00',
        'has_second_game' => true,
        'second_game_time' => '21:30',
        'has_dinner' => true,
        'dinner_time' => '20:30',
        'description' => 'Nos vemos en casa.',
        'status' => 'open',
    ]);

    $guest = $this->meetup->invitations()->create(['display_name' => 'Invitado calendario']);
    $this->publicUrl = route('meetups.public.guest.calendar', [
        $this->meetup->public_token,
        $guest->id,
        MeetupPersonalLink::credential($this->meetup, $guest),
    ]);

    $this->privateUrl = route(
        'meetups.calendar',
        $this->meetup
    );
});

test('la invitacion publica permite descargar el calendario sin cuenta', function () {
    $response = $this->get($this->publicUrl)
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    $content = str_replace("\r\n ", '', $response->getContent());

    expect($content)
        ->toContain('BEGIN:VCALENDAR')
        ->toContain('BEGIN:VEVENT')
        ->toContain('SUMMARY:Sábado de juegos')
        ->toContain('DTSTART:20261205T160000Z')
        ->toContain('Segunda partida: 21:30 h')
        ->toContain('Cena: 20:30 h')
        ->toContain('END:VCALENDAR');
});

test('el horario de verano tambien se convierte correctamente a UTC', function () {
    $this->meetup->update([
        'starts_on' => '2027-07-10',
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->toContain('DTSTART:20270710T150000Z');
});

test('sin hora de inicio se crea un evento de dia completo', function () {
    $this->meetup->update([
        'first_game_time' => null,
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->toContain('DTSTART;VALUE=DATE:20261205')
        ->toContain('DTEND;VALUE=DATE:20261206');
});

test('el calendario nunca incluye comentarios ni credenciales privadas', function () {
    $credential = bin2hex(random_bytes(32));

    $guest = $this->meetup->invitations()->create([
        'display_name' => 'Nombre privado',
        'comment' => 'Comentario secreto',
        'responded_at' => now(),
    ]);

    $guest->forceFill([
        'response_token_hash' => hash('sha256', $credential),
    ])->save();

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->not->toContain('Nombre privado')
        ->not->toContain('Comentario secreto')
        ->not->toContain($credential)
        ->not->toContain($guest->response_token_hash)
        ->not->toContain($this->meetup->public_token);
});

test('el propietario puede descargar el calendario privado', function () {
    $this->actingAs($this->owner)
        ->get($this->privateUrl)
        ->assertOk()
        ->assertDownload('clover-partida-'.$this->meetup->id.'.ics');
});

test('otra cuenta no puede descargar un calendario privado', function () {
    $this->actingAs(User::factory()->create())
        ->get($this->privateUrl)
        ->assertForbidden();
});

test('los borradores y las partidas canceladas no tienen calendario publico', function ($status) {
    $this->meetup->update(['status' => $status]);

    $this->get($this->publicUrl)->assertNotFound();
})->with(['draft', 'cancelled']);

test('las partidas cerradas conservan el calendario', function () {
    $this->meetup->update(['status' => 'closed']);

    $this->get($this->publicUrl)->assertOk();
});

test('las actividades desactivadas no aparecen en el calendario', function () {
    $this->meetup->update([
        'has_second_game' => false,
        'has_dinner' => false,
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->not->toContain('Segunda partida:')
        ->not->toContain('Cena:');
});

test('los textos especiales se escapan y las lineas respetan UTF-8', function () {
    $this->meetup->update([
        'name' => 'Juegos, cena; amigos',
        'description' => "Primera línea\n".str_repeat('ñáé ', 100),
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    $content = $response->getContent();

    $unfolded = str_replace("\r\n ", '', $content);

    expect($unfolded)
        ->toContain('SUMMARY:Juegos\, cena\; amigos')
        ->toContain('Primera línea\n');

    foreach (explode("\r\n", $content) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
        expect(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
});


test('el enlace comun ya no descarga el calendario', function () {
    $this->get(route('meetups.public.calendar', $this->meetup->public_token))->assertNotFound();
});
