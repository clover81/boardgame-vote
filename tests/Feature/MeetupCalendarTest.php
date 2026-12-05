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
        ->toContain('DTEND:20261205T213000Z')
        ->toContain('Segunda partida: 21:30 h')
        ->toContain('Cena: 20:30 h')
        ->toContain('END:VCALENDAR');
});

test('la invitación abre Google Calendar con los datos del evento y sin el enlace personal', function () {
    $this->meetup->invitations()->sole()->update(['comment' => 'Comentario secreto']);
    $this->meetup->update(['starts_on' => '2027-07-10']);

    $invitationUrl = str($this->publicUrl)->beforeLast('/calendar')->toString();
    $this->get($invitationUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarUrl', $this->publicUrl)
            ->where('googleCalendarUrl', function (string $url) use ($invitationUrl) {
                expect($url)->toStartWith('https://calendar.google.com/calendar/r/eventedit?');
                parse_str(parse_url($url, PHP_URL_QUERY), $params);

                expect($params['action'])->toBe('TEMPLATE')
                    ->and($params['text'])->toBe('Sábado de juegos')
                    ->and($params['dates'])->toBe('20270710T150000Z/20270710T203000Z')
                    ->and($params['stz'])->toBe('Europe/Madrid')
                    ->and($params['etz'])->toBe('Europe/Madrid')
                    ->and($params['details'])->toContain('Segunda partida: 21:30 h', 'Cena: 20:30 h', 'Nos vemos en casa.')
                    ->not->toContain('Comentario secreto', 'Invitado calendario', $invitationUrl, $this->meetup->public_token, basename($invitationUrl));

                return true;
            })
        );
});

test('los calendarios empiezan a la hora de la primera actividad programada', function (
    ?string $firstGame,
    ?string $secondGame,
    ?string $dinner,
    string $start,
    string $end,
) {
    $this->meetup->update([
        'first_game_time' => $firstGame,
        'second_game_time' => $secondGame,
        'dinner_time' => $dinner,
    ]);

    $this->get($this->publicUrl)
        ->assertOk()
        ->assertSee("DTSTART:{$start}", false)
        ->assertSee("DTEND:{$end}", false);

    $invitationUrl = str($this->publicUrl)->beforeLast('/calendar')->toString();
    $this->get($invitationUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('googleCalendarUrl', function (string $url) use ($start, $end) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);

                return $params['dates'] === "{$start}/{$end}";
            })
        );
})->with([
    'cena antes de jugar' => ['20:30', null, '20:20', '20261205T192000Z', '20261205T203000Z'],
    'solo hay hora de cena' => [null, null, '20:20', '20261205T192000Z', '20261205T202000Z'],
    'solo hay hora del segundo turno' => [null, '21:30', null, '20261205T203000Z', '20261205T213000Z'],
]);

test('Google Calendar conserva el día completo y se oculta al cancelar la partida', function () {
    $this->meetup->update([
        'first_game_time' => null,
        'second_game_time' => null,
        'dinner_time' => null,
        'status' => 'closed',
    ]);
    $invitationUrl = str($this->publicUrl)->beforeLast('/calendar')->toString();

    $this->get($invitationUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('googleCalendarUrl', function (string $url) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);

                return $params['dates'] === '20261205/20261206';
            })
        );

    $this->meetup->update(['status' => 'cancelled']);

    $this->get($invitationUrl)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarUrl', null)
            ->where('googleCalendarUrl', null)
        );
});

test('el horario de verano tambien se convierte correctamente a UTC', function () {
    $this->meetup->update([
        'starts_on' => '2027-07-10',
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->toContain('DTSTART:20270710T150000Z')
        ->toContain('DTEND:20270710T203000Z');
});

test('sin ninguna hora se crea un evento de día completo', function () {
    $this->meetup->update([
        'first_game_time' => null,
        'second_game_time' => null,
        'dinner_time' => null,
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

test('el panel del organizador ofrece Google Calendar para una partida próxima', function () {
    $this->travelTo(now()->setDate(2026, 12, 4)->startOfDay());

    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.google_calendar_url', function (string $url) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);

                return parse_url($url, PHP_URL_HOST) === 'calendar.google.com'
                    && $params['dates'] === '20261205T160000Z/20261205T213000Z';
            })
        );

    $this->meetup->update(['status' => 'cancelled']);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.google_calendar_url', null));
});

test('el propietario puede descargar el calendario privado', function () {
    $this->actingAs($this->owner)
        ->get($this->privateUrl)
        ->assertOk()
        ->assertDownload('clover-partida-'.$this->meetup->id.'.ics')
        ->assertSee('DTEND:20261205T213000Z', false);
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
        'second_game_time' => '22:00',
        'dinner_time' => '23:45',
    ]);

    $response = $this->get($this->publicUrl)->assertOk();

    expect($response->getContent())
        ->toContain('DTEND:20261205T170000Z')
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
