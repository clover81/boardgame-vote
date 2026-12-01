<?php

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->other = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Invitado',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->foreignPlayer = Player::create([
        'created_by' => $this->other->id,
        'name' => 'Jugador ajeno',
        'is_active' => true,
    ]);

    $this->payload = [
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'first_game_time' => '17:00',
        'has_second_game' => true,
        'second_game_time' => '21:30',
        'has_dinner' => true,
        'dinner_time' => '20:30',
        'description' => 'Nos vemos en casa.',
        'notify_by_email' => true,
        'submission_key' => (string) Str::uuid(),
        'player_ids' => [$this->player->id],
    ];
});

test('solo las cuentas autenticadas gestionan partidas', function () {
    $this->get(route('meetups.index'))
        ->assertRedirect(route('login'));

    $this->post(route('meetups.store'), $this->payload)
        ->assertRedirect(route('login'));
});

test('el organizador puede crear una partida con invitados', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $meetup = Meetup::query()->sole();

    expect($meetup->created_by)->toBe($this->owner->id)
        ->and($meetup->status)->toBe('draft')
        ->and($meetup->has_second_game)->toBeTrue()
        ->and($meetup->has_dinner)->toBeTrue();

    $this->assertDatabaseHas('meetup_invitations', [
        'meetup_id' => $meetup->id,
        'player_id' => $this->player->id,
        'display_name' => 'Invitado',
        'color' => 'yellow',
        'responded_at' => null,
    ]);

    $this->get(route('meetups.show', $meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/show')
            ->where('meetup.name', 'Sábado de juegos')
            ->has('invitations', 1)
            ->missing('meetup.public_token')
            ->missing('invitations.0.response_token_hash')
        );
});

test('no se pueden invitar jugadores de otra cuenta', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), [
            ...$this->payload,
            'player_ids' => [$this->foreignPlayer->id],
        ])
        ->assertSessionHasErrors('player_ids.0');

    $this->assertDatabaseCount('meetups', 0);
});

test('no se pueden invitar jugadores inactivos', function () {
    $this->player->update(['is_active' => false]);

    $this->actingAs($this->owner)
        ->post(route('meetups.store'), $this->payload)
        ->assertSessionHasErrors('player_ids.0');

    $this->assertDatabaseCount('meetups', 0);
});

test('repetir el mismo formulario no duplica la partida', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->post(route('meetups.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('meetups', 1);
    $this->assertDatabaseCount('meetup_invitations', 1);
});

test('otra cuenta no puede ver una partida ajena', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), $this->payload);

    $meetup = Meetup::query()->sole();

    $this->actingAs($this->other)
        ->get(route('meetups.show', $meetup))
        ->assertForbidden();

    $this->get(route('meetups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/index')
            ->has('meetups', 0)
        );
});

test('las partidas de una sola partida no guardan horarios desactivados', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), [
            ...$this->payload,
            'has_second_game' => false,
            'has_dinner' => false,
        ])
        ->assertSessionHasNoErrors();

    $meetup = Meetup::query()->sole();

    expect($meetup->second_game_time)->toBeNull()
        ->and($meetup->dinner_time)->toBeNull();
});

test('no se admite un plazo de confirmacion ya vencido', function () {
    $this->actingAs($this->owner)
        ->post(route('meetups.store'), [
            ...$this->payload,
            'response_deadline_at' => now('Europe/Madrid')
                ->subHour()
                ->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasErrors('response_deadline_at');

    $this->assertDatabaseCount('meetups', 0);
});

test('el plazo de respuesta se guarda en UTC', function () {
    $deadline = now('Europe/Madrid')->addDay()->startOfHour();

    $this->actingAs($this->owner)
        ->post(route('meetups.store'), [
            ...$this->payload,
            'response_deadline_at' => $deadline->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasNoErrors();

    $meetup = Meetup::query()->sole();

    expect($meetup->response_deadline_at->timestamp)
        ->toBe($deadline->timestamp);
});
