<?php

namespace App\Passkeys;

use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;

/**
 * Lee la credencial una sola vez, como el paquete, pero deja el motivo real
 * en el registro si falla. Antes se leía dos veces y, en CI, el alta llegó a
 * fallar en la lectura del paquete sin que la nuestra anotara nada.
 */
class LoggedPasskeyVerificationRequest extends PasskeyVerificationRequest
{
    protected function passedValidation(): void
    {
        try {
            $this->publicKeyCredential = WebAuthn::fromJson(
                json_encode($this->input('credential')) ?: '{}',
                PublicKeyCredential::class
            );
        } catch (Throwable $exception) {
            PasskeyFailureLog::record('verification parsing', $exception);

            throw ValidationException::withMessages([
                'credential' => __('Invalid credential format.'),
            ]);
        }
    }
}
