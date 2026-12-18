<?php

use App\Models\GameCollection;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('explica en español que falta el nombre', function () {
    $this->actingAs($this->user)
        ->from('/collections')
        ->post('/collections', ['name' => ''])
        ->assertRedirect('/collections')
        ->assertSessionHasErrors([
            'name' => 'Escribe un nombre para la colección.',
        ]);
});

it('explica en español que el nombre es demasiado largo', function () {
    $this->actingAs($this->user)
        ->from('/collections')
        ->post('/collections', ['name' => str_repeat('a', 256)])
        ->assertSessionHasErrors([
            'name' => 'El nombre no puede superar los 255 caracteres.',
        ]);
});

it('explica en español que ya existe una colección con ese nombre', function () {
    GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Viaje',
    ]);

    $this->actingAs($this->user)
        ->from('/collections')
        ->post('/collections', ['name' => 'Viaje'])
        ->assertSessionHasErrors([
            'name' => 'Ya tienes una colección con ese nombre.',
        ]);

    expect(GameCollection::where('name', 'Viaje')->count())->toBe(1);
});
