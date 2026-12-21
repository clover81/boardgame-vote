<?php

namespace App\Passkeys;

use Laravel\Passkeys\Actions\StorePasskey;
use Throwable;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialCreationOptions;

class LoggedStorePasskey extends StorePasskey
{
    protected function validate(
        AuthenticatorAttestationResponse $response,
        PublicKeyCredentialCreationOptions $options
    ): CredentialRecord {
        try {
            return parent::validate($response, $options);
        } catch (Throwable $exception) {
            PasskeyFailureLog::record('registration', $exception);

            throw $exception;
        }
    }
}
