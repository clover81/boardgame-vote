<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Invitado confirmado',
        'is_active' => true,
        'color' => 'yellow',
    ]);

    $this->otherPlayer = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Invitado pendiente',
        'is_active' => true,
        'color' => 'teal',
    ]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
        'has_dinner' => true,
        'first_game_time' => '17:00',
    ]);

    $this->credential = bin2hex(random_bytes(32));

    $this->guest = $this->meetup->invitations()->create([
        'player_id' => $this->player->id,
        'display_name' => $this->player->name,
        'color' => $this->player->color,
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'comment' => 'Comentario privado',
        'responded_at' => now(),
    ]);

    $this->guest->forceFill([
        'response_token_hash' => hash('sha256', $this->credential),
    ])->save();

    $this->pending = $this->meetup->invitations()->create([
        'player_id' => $this->otherPlayer->id,
        'display_name' => $this->otherPlayer->name,
    ]);

    $this->payload = [
        'name' => 'Nueva tarde de juegos',
        'confirm_schedule_change' => true,
        'starts_on' => now('Europe/Madrid')->addDays(5)->toDateString(),
        'first_game_time' => '18:00',
        'has_second_game' => true,
        'second_game_time' => '22:00',
        'has_dinner' => true,
        'dinner_time' => '21:00',
        'description' => 'Cambio de horario.',
        'notify_by_email' => false,
        'submission_key' => (string) Str::uuid(),
        'player_ids' => [
            $this->player->id,
            $this->otherPlayer->id,
        ],
    ];
});

test('la edicion precarga los datos y protege los invitados confirmados', function () {
    $this->actingAs($this->owner)
        ->get(route('meetups.edit', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/create')
            ->where('editingId', $this->meetup->id)
            ->where('initial.name', $this->meetup->name)
            ->where('lockedActivities', true)
            ->where('hasResponses', true)
            ->where('protectedPlayerIds', [$this->player->id])
        );
});

test('editar los detalles conserva el enlace y las respuestas', function () {
    $token = $this->meetup->public_token;

    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), $this->payload)
        ->assertRedirect(route('meetups.show', $this->meetup))
        ->assertSessionHasNoErrors();

    $meetup = $this->meetup->fresh();
    $guest = $this->guest->fresh();

    expect($meetup->name)->toBe('Nueva tarde de juegos')
        ->and($meetup->public_token)->toBe($token)
        ->and($meetup->status)->toBe('open')
        ->and($meetup->notify_by_email)->toBeFalse()
        ->and($guest->first_game)->toBe('yes')
        ->and($guest->comment)->toBe('Comentario privado')
        ->and($guest->response_token_hash)
        ->toBe(hash('sha256', $this->credential));
});

test('se pueden retirar invitados pendientes y anadir otros nuevos', function () {
    $new = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Nuevo invitado',
        'is_active' => true,
    ]);

    $this->actingAs($this->owner)
        ->patch(route('meetups.update', ['meetup' => $this->meetup, 'volver' => 'asistencia']), [
            ...$this->payload,
            'player_ids' => [$this->player->id, $new->id],
        ])
        ->assertRedirect(route('meetups.show', $this->meetup).'#asistencia')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('meetup_attendance_updated', $this->meetup->id)
        ->assertSessionMissing('success');

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.attendance_updated', true));
    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.attendance_updated', false));

    $this->assertDatabaseMissing('meetup_invitations', [
        'id' => $this->pending->id,
    ]);

    $this->assertDatabaseHas('meetup_invitations', [
        'meetup_id' => $this->meetup->id,
        'player_id' => $new->id,
        'responded_at' => null,
    ]);

    expect($this->guest->fresh()->first_game)->toBe('yes');
});

test('no se puede retirar a un invitado confirmado', function () {
    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), [
            ...$this->payload,
            'player_ids' => [$this->otherPlayer->id],
        ])
        ->assertSessionHasErrors('player_ids');

    expect($this->guest->fresh()->first_game)->toBe('yes');
});

test('una partida abierta protege las actividades originales', function () {
    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), [
            ...$this->payload,
            'has_second_game' => false,
        ])
        ->assertSessionHasErrors('has_second_game');

    expect($this->meetup->fresh()->has_second_game)->toBeTrue();
});

test('duplicar precarga invitados sin crear registros ni compartir respuestas', function () {
    $this->actingAs($this->owner)
        ->get(route('meetups.duplicate', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/create')
            ->where('duplicating', true)
            ->where('duplicatingFromId', $this->meetup->id)
            ->where('initial.name', $this->meetup->name)
            ->where('initial.response_deadline_at', '')
            ->has('initial.player_ids', 2)
            ->missing('initial.comment')
            ->missing('initial.public_token')
        );

    $this->assertDatabaseCount('meetups', 1);
});

test('guardar una partida duplicada crea nuevos enlaces y respuestas pendientes', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $new = Meetup::query()
        ->where('id', '<>', $this->meetup->id)
        ->sole();

    expect($new->status)->toBe('draft')
        ->and($new->public_token)->not->toBe($this->meetup->public_token)
        ->and($new->invitations()->count())->toBe(2)
        ->and($new->invitations()->whereNotNull('responded_at')->count())->toBe(0)
        ->and($new->invitations()->whereNotNull('response_token_hash')->count())->toBe(0)
        ->and($this->guest->fresh()->comment)->toBe('Comentario privado');
});

test('la duplicacion omite jugadores inactivos', function () {
    $this->otherPlayer->update(['is_active' => false]);

    $this->actingAs($this->owner)
        ->get(route('meetups.duplicate', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('initial.player_ids', [$this->player->id])
        );
});

test('otra cuenta no puede editar ni duplicar partidas ajenas', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('meetups.edit', $this->meetup))
        ->assertForbidden();

    $this->get(route('meetups.duplicate', $this->meetup))
        ->assertForbidden();

    $this->patch(route('meetups.update', $this->meetup), $this->payload)
        ->assertForbidden();
});

test('las partidas canceladas se pueden duplicar pero no editar', function () {
    $this->meetup->update(['status' => 'cancelled']);

    $this->actingAs($this->owner)
        ->get(route('meetups.edit', $this->meetup))
        ->assertForbidden();

    $this->patch(route('meetups.update', $this->meetup), $this->payload)
        ->assertForbidden();

    $this->get(route('meetups.duplicate', $this->meetup))
        ->assertOk();
});

test('cambiar horarios con respuestas requiere confirmacion expresa', function () {
    $date = $this->meetup->starts_on->toDateString();

    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), [
            ...$this->payload,
            'confirm_schedule_change' => false,
        ])
        ->assertSessionHasErrors('confirm_schedule_change');

    expect($this->meetup->fresh()->starts_on->toDateString())->toBe($date)
        ->and($this->guest->fresh()->first_game)->toBe('yes');
});

test('editar otros datos sin cambiar horarios no requiere confirmacion', function () {
    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), [
            ...$this->payload,
            'starts_on' => $this->meetup->starts_on->toDateString(),
            'first_game_time' => '17:00',
            'second_game_time' => null,
            'dinner_time' => null,
            'confirm_schedule_change' => false,
        ])
        ->assertSessionHasNoErrors();
});

test('sin respuestas se pueden cambiar los horarios sin confirmacion', function () {
    $this->guest->forceFill([
        'responded_at' => null,
        'response_token_hash' => null,
        'first_game' => null,
        'second_game' => null,
        'dinner' => null,
        'comment' => null,
    ])->save();

    $this->actingAs($this->owner)
        ->patch(route('meetups.update', $this->meetup), [
            ...$this->payload,
            'confirm_schedule_change' => false,
        ])
        ->assertSessionHasNoErrors();
});

test('el panel distingue confirmaciones de jugadores inactivos', function () {
    $this->player->update(['is_active' => false]);

    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations.0.id', $this->guest->id)
            ->where('invitations.0.first_game', 'yes')
            ->where('invitations.0.available_for_poll', false)
            ->where('invitations.1.available_for_poll', true)
        );
});
