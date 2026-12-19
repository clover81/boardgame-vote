<?php

namespace App\Actions\Collections;

/**
 * Resultado de confirmar una baja de BGG: si se retiró y el mensaje para
 * el propietario (éxito o motivo por el que no se aplicó).
 */
final readonly class BggRemovalOutcome
{
    private function __construct(
        public bool $removed,
        public string $message,
    ) {}

    public static function removed(string $message): self
    {
        return new self(true, $message);
    }

    public static function failed(string $message): self
    {
        return new self(false, $message);
    }
}
