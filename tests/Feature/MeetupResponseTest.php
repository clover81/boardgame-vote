<?php

use App\Models\Meetup;
use App\Models\User;
use App\Services\MeetupResponseService;
use App\Support\MeetupPersonalLink;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Partida de pruebas',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'has_second_game' => true,
        'has_dinner' => true,
        'status' => 'open',
    ]);

    $this->guest = $this->meetup->invitations()->create([
        'display_name' => 'Invitado',
        'color' => 'yellow',
    ]);

    $this->token = MeetupPersonalLink::credential($this->meetup, $this->guest);
    $this->service = app(MeetupResponseService::class);

    $this->answers = [
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'comment' => 'Llegaré sobre las 20:30.',
    ];
});

test('un invitado puede confirmar su asistencia', function () {
    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($result['changed'])->toBeTrue()
        ->and($result['invitation']->hasResponded())->toBeTrue();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->guest->id,
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'response_token_hash' => null,
    ]);
});

test('un invitado puede venir solamente a cenar', function () {
    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [
            'first_game' => 'no',
            'second_game' => 'no',
            'dinner' => 'yes',
        ]
    );

    expect($result['invitation']->first_game)->toBe('no')
        ->and($result['invitation']->second_game)->toBe('no')
        ->and($result['invitation']->dinner)->toBe('yes');
});

test('el mismo invitado puede cambiar sus planes', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [
            ...$this->answers,
            'second_game' => 'yes',
            'comment' => 'Finalmente me quedo a todo.',
        ]
    );

    expect($result['changed'])->toBeTrue()
        ->and($result['invitation']->second_game)->toBe('yes')
        ->and($result['invitation']->comment)
        ->toBe('Finalmente me quedo a todo.');
});

test('un reintento identico no genera otra confirmacion', function () {
    $first = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $second = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($first['changed'])->toBeTrue()
        ->and($second['changed'])->toBeFalse()
        ->and($second['invitation']->responded_at->timestamp)
        ->toBe($first['invitation']->responded_at->timestamp);
});

test('otra credencial no puede sobrescribir una respuesta', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        bin2hex(random_bytes(32)),
        [...$this->answers, 'first_game' => 'no']
    );
})->throws(HttpException::class);

test('una credencial no puede reclamar dos invitados', function () {
    $other = $this->meetup->invitations()->create([
        'display_name' => 'Otro invitado',
    ]);

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $this->service->respond(
        $this->meetup,
        $other->id,
        $this->token,
        $this->answers
    );
})->throws(HttpException::class);

test('no se puede responder a una invitacion de otra partida', function () {
    $other = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Otra reunión',
        'starts_on' => $this->meetup->starts_on,
        'status' => 'open',
    ]);

    $guest = $other->invitations()->create([
        'display_name' => 'Otro invitado',
    ]);

    $this->service->respond(
        $this->meetup,
        $guest->id,
        $this->token,
        $this->answers
    );
})->throws(ModelNotFoundException::class);

test('no se admiten respuestas en estados no abiertos', function ($status) {
    $this->meetup->update(['status' => $status]);

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );
})->with([
    'draft',
    'closed',
    'cancelled',
])->throws(HttpException::class);

test('no se admiten respuestas fuera de plazo', function () {
    $this->meetup->update([
        'response_deadline_at' => now()->subMinute(),
    ]);

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );
})->throws(HttpException::class);

test('solo se admiten respuestas validas', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [...$this->answers, 'first_game' => 'invalid']
    );
})->throws(ValidationException::class);

test('los comentarios no pueden superar los mil caracteres', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [
            ...$this->answers,
            'comment' => str_repeat('a', 1001),
        ]
    );
})->throws(ValidationException::class);

test('las actividades desactivadas no guardan respuestas', function () {
    $this->meetup->update([
        'has_second_game' => false,
        'has_dinner' => false,
    ]);

    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($result['invitation']->second_game)->toBeNull()
        ->and($result['invitation']->dinner)->toBeNull();
});

test('las credenciales invalidas se rechazan', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        'token-invalido',
        $this->answers
    );
})->throws(HttpException::class);
