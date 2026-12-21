<?php

use App\Models\User;
use App\Passkeys\LoggedStorePasskey;
use App\Passkeys\LoggedVerifyPasskey;
use Illuminate\Support\Facades\Log;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;

beforeEach(function () {
    config(['passkeys.relying_party_id' => 'localhost', 'passkeys.allowed_origins' => ['http://localhost']]);
    Log::spy();
});

$badCredential = [
    'id' => 'abc',
    'rawId' => 'abc',
    'type' => 'public-key',
    'response' => ['clientDataJSON' => 'no-es-base64-valido', 'attestationObject' => '!!'],
];

test('un alta de clave rechazada deja el motivo real en el registro', function () use ($badCredential) {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson('/user/passkeys', ['name' => 'Móvil', 'credential' => $badCredential])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('credential');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'Passkey registration parsing failed'
        && $context['exception'] !== ''
        && ! str_contains(json_encode($context), 'no-es-base64-valido'));
});

test('una entrada con clave rechazada también lo deja', function () use ($badCredential) {
    $this->postJson('/passkeys/login', ['credential' => $badCredential])->assertUnprocessable();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'Passkey verification parsing failed');
});

test('el paquete usa las versiones que anotan el motivo', function () {
    expect(app(StorePasskey::class))->toBeInstanceOf(LoggedStorePasskey::class)
        ->and(app(VerifyPasskey::class))->toBeInstanceOf(LoggedVerifyPasskey::class);
});
