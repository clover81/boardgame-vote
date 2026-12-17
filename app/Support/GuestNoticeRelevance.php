<?php

namespace App\Support;

use App\Models\MeetupInvitation;
use App\Models\Poll;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Un aviso a un invitado espera en la cola: antes de enviarlo (correo o
 * móvil) se comprueba que sigue teniendo sentido. La quedada puede haberse
 * cancelado, el invitado retirado, la votación cerrado o el voto completado.
 * Las cancelaciones también requieren un enlace personal vigente.
 */
final class GuestNoticeRelevance
{
    /** @param array{kind: string, invitation: int, poll?: int|null, deadline?: string|null}|null $context */
    public static function stillRelevant(?array $context, int $playerId, string $actionUrl): bool
    {
        // Avisos encolados antes de este cambio, o sin quedada detrás.
        if ($context === null) {
            return true;
        }

        $guest = MeetupInvitation::query()->with('meetup')->find($context['invitation']);
        $meetup = $guest?->meetup;

        // Invitado retirado o quedada borrada: su enlace ya no funciona.
        if ($guest === null || $meetup === null || $guest->player_id !== $playerId) {
            return false;
        }

        // La fase y el turno van en la consulta. La ruta identifica el enlace
        // personal, que el organizador puede haber regenerado mientras tanto.
        if (parse_url($actionUrl, PHP_URL_PATH) !== parse_url(MeetupPersonalLink::url($meetup, $guest), PHP_URL_PATH)) {
            return false;
        }

        if ($context['kind'] === 'cancelled') {
            return $meetup->status === 'cancelled';
        }

        if ($meetup->status === 'cancelled') {
            return false;
        }

        $poll = isset($context['poll']) ? Poll::query()->find($context['poll']) : null;

        return match ($context['kind']) {
            // Abierta y con el plazo y la fecha por delante: aún puede responder.
            'invitation' => $meetup->acceptsResponses(),
            'attendance_reminder' => $meetup->acceptsResponses() && $guest->responded_at === null
                && self::sameDeadline($context, $meetup->response_deadline_at),
            'poll_opened' => $poll?->status === 'open',
            'voting_reminder' => $poll?->status === 'open'
                && $poll->voting_deadline_at?->isFuture() === true
                && self::sameDeadline($context, $poll->voting_deadline_at)
                && ! $poll->participants()
                    ->where('player_id', $guest->player_id)
                    ->withCompletedVote($poll->requiredVoteCount($poll->candidates()->count()))
                    ->exists(),
            default => true,
        };
    }

    /**
     * El recordatorio anuncia un plazo: si el organizador lo ha movido o
     * quitado mientras esperaba, el aviso ya no es cierto. Los encolados
     * antes de guardar el plazo no se comprueban.
     *
     * @param  array{deadline?: string|null}  $context
     */
    private static function sameDeadline(array $context, ?CarbonInterface $current): bool
    {
        if (! array_key_exists('deadline', $context)) {
            return true;
        }

        if ($context['deadline'] === null || $current === null) {
            return $context['deadline'] === $current;
        }

        return CarbonImmutable::parse($context['deadline'])->equalTo($current);
    }
}
