<?php

use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Str;

/*
 * A8: reenviar el formulario de un jugador nuevo (doble toque, reintento
 * tras perder la conexión) no lo crea dos veces; dos formularios distintos
 * sí crean dos jugadores aunque se llamen igual.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->send = fn (array $data = []) => $this->post(route('players.store'), [
        'name' => 'Ana', 'color' => 'violet', ...$data,
    ]);
});

test('el mismo envío repetido crea un solo jugador y responde igual', function () {
    $key = (string) Str::uuid();

    ($this->send)(['submission_key' => $key])->assertRedirect(route('players.index'))->assertSessionHas('success');
    ($this->send)(['submission_key' => $key])->assertRedirect(route('players.index'))->assertSessionHas('success');

    expect(Player::where('created_by', $this->user->id)->count())->toBe(1);
});

test('dos formularios con el mismo nombre crean dos jugadores', function () {
    ($this->send)(['submission_key' => (string) Str::uuid()]);
    ($this->send)(['submission_key' => (string) Str::uuid()]);
    // Clientes antiguos, sin clave: como hasta ahora.
    ($this->send)();

    expect(Player::where('created_by', $this->user->id)->where('name', 'Ana')->count())->toBe(3);
});

test('la clave es de cada organizador y debe ser válida', function () {
    $key = (string) Str::uuid();
    ($this->send)(['submission_key' => $key]);

    $other = User::factory()->create();
    $this->actingAs($other);
    ($this->send)(['submission_key' => $key])->assertRedirect(route('players.index'));
    expect(Player::where('created_by', $other->id)->count())->toBe(1);

    ($this->send)(['submission_key' => 'no-es-una-clave'])->assertSessionHasErrors('submission_key');
});

test('la clave no viaja al serializar el jugador', function () {
    ($this->send)(['submission_key' => (string) Str::uuid()]);

    expect(Player::sole()->toArray())->not->toHaveKey('submission_key');
});
