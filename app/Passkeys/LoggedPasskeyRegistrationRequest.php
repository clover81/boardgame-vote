<?php

namespace App\Passkeys;

use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;

class LoggedPasskeyRegistrationRequest extends PasskeyRegistrationRequest
{
    protected function passedValidation(): void
    {
        try {
            WebAuthn::fromJson(json_encode($this->input('credential')) ?: '{}', PublicKeyCredential::class);
        } catch (Throwable $exception) {
            PasskeyFailureLog::record('registration parsing', $exception);
        }

        parent::passedValidation();
    }
}
