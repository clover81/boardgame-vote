<?php

namespace App\Passkeys;

use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;

class LoggedPasskeyVerificationRequest extends PasskeyVerificationRequest
{
    protected function passedValidation(): void
    {
        try {
            WebAuthn::fromJson(json_encode($this->input('credential')) ?: '{}', PublicKeyCredential::class);
        } catch (Throwable $exception) {
            PasskeyFailureLog::record('verification parsing', $exception);
        }

        parent::passedValidation();
    }
}
