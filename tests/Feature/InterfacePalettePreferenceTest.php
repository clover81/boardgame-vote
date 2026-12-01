<?php

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    config(['app.original_palette_user_id' => null]);

    $this->user = User::factory()->create();
});

test('un usuario puede elegir la interfaz original', function () {
    $this->actingAs($this->user)
        ->patch(route('appearance.update'), [
            'ui_palette' => 'original',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('appearance.edit'));

    expect($this->user->fresh()->ui_palette)->toBe('original');

    $this->get('/games')
        ->assertInertia(fn (Assert $page) =>
            $page->where('ui_palette', 'original')
        );
});

test('el propietario tambien puede elegir calm blue', function () {
    config([
        'app.original_palette_user_id' =>
            (string) $this->user->id,
    ]);

    $this->actingAs($this->user)
        ->patch(route('appearance.update'), [
            'ui_palette' => 'calm-blue',
        ])
        ->assertSessionHasNoErrors();

    $this->get('/games')
        ->assertInertia(fn (Assert $page) =>
            $page->where('ui_palette', 'calm-blue')
        );
});

test('la preferencia puede cambiarse varias veces', function () {
    $this->actingAs($this->user);

    foreach (['original', 'calm-blue', 'original'] as $palette) {
        $this->patch(route('appearance.update'), [
            'ui_palette' => $palette,
        ])->assertSessionHasNoErrors();

        expect($this->user->fresh()->ui_palette)
            ->toBe($palette);
    }
});

test('no se admiten paletas desconocidas', function () {
    $this->actingAs($this->user)
        ->patch(route('appearance.update'), [
            'ui_palette' => 'invalid',
        ])
        ->assertSessionHasErrors('ui_palette');

    expect($this->user->fresh()->ui_palette)->toBeNull();
});

test('una cuenta no puede cambiar la interfaz de otra', function () {
    $other = User::factory()->create();

    $this->actingAs($this->user)
        ->patch(route('appearance.update'), [
            'user_id' => $other->id,
            'ui_palette' => 'original',
        ])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh()->ui_palette)
        ->toBe('original')
        ->and($other->fresh()->ui_palette)
        ->toBeNull();
});

test('un visitante no puede guardar preferencias', function () {
    $this->patch(route('appearance.update'), [
        'ui_palette' => 'original',
    ])->assertRedirect(route('login'));
});

test('la creacion de una cuenta conserva la interfaz seleccionada', function () {
    $user = app(CreateNewUser::class)->create([
        'name' => 'Nuevo amigo',
        'email' => 'nuevo-amigo@example.test',
        'password' => 'Password-12345!',
        'password_confirmation' => 'Password-12345!',
        'ui_palette' => 'original',
    ]);

    expect($user->fresh()->ui_palette)->toBe('original');
});

test('la creacion de una cuenta rechaza paletas invalidas', function () {
    expect(fn () => app(CreateNewUser::class)->create([
        'name' => 'Nuevo amigo',
        'email' => 'nuevo-amigo@example.test',
        'password' => 'Password-12345!',
        'password_confirmation' => 'Password-12345!',
        'ui_palette' => 'invalid',
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseMissing('users', [
        'email' => 'nuevo-amigo@example.test',
    ]);
});

test('la creacion de una cuenta sin preferencia mantiene el comportamiento anterior', function () {
    $user = app(CreateNewUser::class)->create([
        'name' => 'Nuevo amigo',
        'email' => 'nuevo-amigo@example.test',
        'password' => 'Password-12345!',
        'password_confirmation' => 'Password-12345!',
    ]);

    expect($user->fresh()->ui_palette)->toBeNull();
});
