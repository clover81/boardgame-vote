<?php

namespace App\Support\Availability;

use App\Models\AvailabilityParticipant;

/**
 * Un aviso de consulta de disponibilidad sigue teniendo sentido si el
 * participante sigue en ella con ese jugador y ese enlace, y la consulta
 * acepta respuestas. El recordatorio, además, solo si aún no ha respondido
 * y el plazo es el mismo que anunciaba.
 */
final class AvailabilityNoticeRelevance
{
    /** @param array{kind: string, invitation: int, deadline?: string|null} $context */
    public static function stillRelevant(array $context, int $playerId, string $actionUrl): bool
    {
        $participant = AvailabilityParticipant::query()->with('poll')->find($context['invitation']);
        $poll = $participant?->poll;

        if ($participant === null || $poll === null || $participant->player_id !== $playerId
            || parse_url($actionUrl, PHP_URL_PATH) !== parse_url(AvailabilityPersonalLink::url($poll, $participant), PHP_URL_PATH)
            || ! $poll->acceptsResponses()) {
            return false;
        }

        return match ($context['kind']) {
            'availability_reminder' => $participant->responded_at === null
                && ($context['deadline'] ?? null) === $poll->responses_close_at?->toIso8601String(),
            default => true,
        };
    }
}
