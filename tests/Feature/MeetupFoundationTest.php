<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->owner = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Invitado de prueba',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Partida del sábado',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'first_game_time' => '17:00',
        'has_second_game' => true,
        'second_game_time' => '21:30',
        'has_dinner' => true,
        'dinner_time' => '20:30',
    ]);

    $this->invitation = $this->meetup->invitations()->create([
        'player_id' => $this->player->id,
        'display_name' => $this->player->name,
        'color' => $this->player->color,
    ]);
});

test('una partida nueva es un borrador con token privado', function () {
    expect($this->meetup->status)->toBe('draft')
        ->and(strlen($this->meetup->public_token))->toBe(64)
        ->and($this->meetup->acceptsResponses())->toBeFalse()
        ->and($this->meetup->creator->id)->toBe($this->owner->id);

    expect($this->meetup->toArray())
        ->not->toHaveKey('public_token');
});

test('cada partida dispone de un token diferente', function () {
    $other = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Otra partida',
        'starts_on' => now()->addDays(5)->toDateString(),
    ]);

    expect($other->public_token)
        ->not->toBe($this->meetup->public_token);
});

test('una partida abierta acepta respuestas', function () {
    $this->meetup->update(['status' => 'open']);

    expect($this->meetup->acceptsResponses())->toBeTrue();
});

test('una partida cerrada o cancelada no acepta respuestas', function ($status) {
    $this->meetup->update(['status' => $status]);

    expect($this->meetup->acceptsResponses())->toBeFalse();
})->with(['closed', 'cancelled']);

test('el plazo limite impide nuevas respuestas', function () {
    $this->meetup->update([
        'status' => 'open',
        'response_deadline_at' => now()->subMinute(),
    ]);

    expect($this->meetup->acceptsResponses())->toBeFalse();
});

test('una partida pasada no acepta respuestas', function () {
    $this->meetup->update([
        'status' => 'open',
        'starts_on' => now('Europe/Madrid')->subDay()->toDateString(),
    ]);

    expect($this->meetup->acceptsResponses())->toBeFalse();
});

test('un invitado empieza sin responder', function () {
    expect($this->invitation->hasResponded())->toBeFalse()
        ->and($this->invitation->first_game)->toBeNull()
        ->and($this->invitation->second_game)->toBeNull()
        ->and($this->invitation->dinner)->toBeNull();
});

test('las respuestas de cada actividad son independientes', function () {
    $this->invitation->update([
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'no',
        'comment' => 'Llegaré algo más tarde.',
        'responded_at' => now(),
    ]);

    expect($this->invitation->fresh()->hasResponded())->toBeTrue();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->invitation->id,
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'no',
        'comment' => 'Llegaré algo más tarde.',
    ]);
});

test('un jugador no puede tener dos invitaciones en la misma partida', function () {
    $this->meetup->invitations()->create([
        'player_id' => $this->player->id,
        'display_name' => $this->player->name,
    ]);
})->throws(UniqueConstraintViolationException::class);

test('la credencial de respuesta no se serializa', function () {
    $this->invitation->forceFill([
        'response_token_hash' => hash('sha256', 'test-token'),
    ])->save();

    expect($this->invitation->fresh()->toArray())
        ->not->toHaveKey('response_token_hash');
});

test('eliminar una partida no elimina sus jugadores', function () {
    $this->meetup->delete();

    $this->assertDatabaseMissing('meetup_invitations', [
        'id' => $this->invitation->id,
    ]);

    $this->assertDatabaseHas('players', [
        'id' => $this->player->id,
    ]);
});
