<?php

namespace App\Passkeys;

use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\CredentialRecord;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredentialRequestOptions;

class LoggedVerifyPasskey extends VerifyPasskey
{
    /**
     * El paquete cambia cualquier fallo de la comprobación por «Unable to
     * verify passkey» sin guardar el original. Se repite la misma
     * comprobación para anotar el motivo y luego decide el paquete.
     */
    protected function validate(
        AuthenticatorAssertionResponse $response,
        Passkey $passkey,
        PublicKeyCredentialRequestOptions $options
    ): CredentialRecord {
        try {
            $source = WebAuthn::fromJson(json_encode($passkey->credential, JSON_THROW_ON_ERROR), CredentialRecord::class);

            return WebAuthn::assertionValidator()->check(
                credentialRecord: $source,
                authenticatorAssertionResponse: $response,
                publicKeyCredentialRequestOptions: $options,
                host: Passkeys::relyingPartyId(),
                userHandle: $source->userHandle,
            );
        } catch (WebauthnException $exception) {
            PasskeyFailureLog::record('verification', $exception);

            return parent::validate($response, $passkey, $options);
        }
    }
}
