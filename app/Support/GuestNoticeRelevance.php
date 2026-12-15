<?php

namespace App\Support;

use App\Models\MeetupInvitation;
use App\Models\Poll;

/**
 * Un aviso a un invitado espera en la cola: antes de enviarlo (correo o
 * móvil) se comprueba que sigue teniendo sentido. La quedada puede haberse
 * cancelado, el invitado retirado, la votación cerrado o el voto completado.
 * Los avisos de cancelación salen siempre.
 */
final class GuestNoticeRelevance
{
    /** @param array{kind: string, invitation: int, poll?: int|null}|null $context */
    public static function stillRelevant(?array $context): bool
    {
        // Avisos encolados antes de este cambio, o sin quedada detrás.
        if ($context === null || $context['kind'] === 'cancelled') {
            return true;
        }

        $guest = MeetupInvitation::query()->with('meetup')->find($context['invitation']);
        $meetup = $guest?->meetup;

        // Invitado retirado o quedada borrada: su enlace ya no funciona.
        if ($guest === null || $meetup === null || $meetup->status === 'cancelled') {
            return false;
        }

        $poll = isset($context['poll']) ? Poll::query()->find($context['poll']) : null;

        return match ($context['kind']) {
            'invitation' => $meetup->status === 'open',
            'attendance_reminder' => $meetup->status === 'open' && $guest->responded_at === null,
            'poll_opened' => $poll?->status === 'open',
            'voting_reminder' => $poll?->status === 'open' && ! $poll->participants()
                ->where('player_id', $guest->player_id)
                ->withCompletedVote($poll->requiredVoteCount($poll->candidates()->count()))
                ->exists(),
            default => true,
        };
    }
}
