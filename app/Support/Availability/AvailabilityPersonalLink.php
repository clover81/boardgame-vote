<?php

namespace App\Support\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use LogicException;
use RuntimeException;

/**
 * Enlace personal de cada invitado a una consulta de disponibilidad:
 * /fechas/{participante}/{código}. El código es un HMAC con dominio propio,
 * así que nunca sirve para una sesión ni al revés. Regenerarlo (cambia
 * response_token_hash) invalida el anterior.
 */
final class AvailabilityPersonalLink
{
    public const CODE_PATTERN = '[A-Za-z0-9_-]{43}';

    public static function code(AvailabilityPoll $poll, AvailabilityParticipant $participant): string
    {
        if ($participant->availability_poll_id !== (int) $poll->id) {
            throw new LogicException('El participante no es de esta consulta.');
        }

        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Application key not configured.');
        }

        $mac = hash_hmac('sha256', implode(':', [
            'clover-availability-personal-v1',
            $poll->public_token,
            $poll->id,
            $participant->id,
            $participant->response_token_hash ?? '',
        ]), $key, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    public static function url(AvailabilityPoll $poll, AvailabilityParticipant $participant): string
    {
        return route('availability.guest', [
            'participant' => $participant->id,
            'code' => self::code($poll, $participant),
        ]);
    }

    /**
     * Consulta y participante del enlace; 404 si el código no coincide.
     * Con $lock, ambos quedan bloqueados en orden (consulta → participante).
     *
     * @return array{AvailabilityPoll, AvailabilityParticipant}
     */
    public static function find(int $participantId, string $code, bool $lock = false): array
    {
        $pollId = AvailabilityParticipant::query()->whereKey($participantId)->value('availability_poll_id');

        if ($pollId === null) {
            throw (new ModelNotFoundException)->setModel(AvailabilityParticipant::class);
        }

        $poll = AvailabilityPoll::query()->whereKey($pollId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->firstOrFail();
        $participant = AvailabilityParticipant::query()
            ->whereKey($participantId)
            ->where('availability_poll_id', $poll->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->firstOrFail();

        abort_unless(
            preg_match('/\A'.self::CODE_PATTERN.'\z/', $code) === 1
                && hash_equals(self::code($poll, $participant), $code),
            404
        );

        return [$poll, $participant];
    }

    /** Invalida el enlace anterior. */
    public static function rotate(AvailabilityParticipant $participant): void
    {
        $participant->forceFill(['response_token_hash' => bin2hex(random_bytes(32))])->save();
    }
}
