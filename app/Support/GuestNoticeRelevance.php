<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Poll;
use App\Support\Availability\AvailabilityNoticeRelevance;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Un aviso a un invitado espera en la cola: antes de enviarlo (correo o
 * móvil) se comprueba que sigue teniendo sentido. La sesión puede haberse
 * cancelado, el invitado retirado, la votación cerrado o el voto completado.
 * Las cancelaciones también requieren un enlace personal vigente.
 */
final class GuestNoticeRelevance
{
    /** @param array{kind: string, invitation: int, poll?: int|null, deadline?: string|null, plays?: array<int, string>, result?: string}|null $context */
    public static function stillRelevant(?array $context, int $playerId, string $actionUrl): bool
    {
        // Avisos encolados antes de este cambio, o sin sesión detrás.
        if ($context === null) {
            return true;
        }

        // Consultas de disponibilidad: el id es del participante, no de una invitación.
        if (str_starts_with($context['kind'], 'availability_')) {
            return AvailabilityNoticeRelevance::stillRelevant($context, $playerId, $actionUrl);
        }

        $guest = MeetupInvitation::query()->with('meetup')->find($context['invitation']);
        $meetup = $guest?->meetup;

        // Invitado retirado o sesión borrada: su enlace ya no funciona.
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
            'poll_opened', 'voting_reminder' => $poll?->status === 'open'
                && MeetupJourney::slotForPoll($meetup, $poll) !== null
                && ($poll->voting_deadline_at === null || $poll->voting_deadline_at->isFuture())
                && self::sameDeadline($context, $poll->voting_deadline_at)
                && $poll->participants()->where('player_id', $playerId)->exists()
                && ! $poll->participants()
                    ->where('player_id', $playerId)
                    ->withCompletedVote($poll->requiredVoteCount($poll->candidates()->count()))
                    ->exists(),
            'poll_decided' => ! isset($context['result']) || ($poll !== null
                && MeetupJourney::slotForPoll($meetup, $poll) !== null
                && $poll->participants()->where('player_id', $playerId)->exists()
                && (self::pollResult($poll)['version'] ?? null) === $context['result']),
            // Solo ese día y si sigue viniendo a alguna partida.
            'day_reminder' => in_array($meetup->status, ['open', 'closed'], true)
                && $meetup->starts_on->toDateString() === now($meetup->timezone ?: 'Europe/Madrid')->toDateString()
                && $guest->responded_at !== null
                && ($guest->first_game === 'yes' || ($meetup->has_second_game && $guest->second_game === 'yes')),
            'plays' => ! isset($context['plays']) || self::samePlays($meetup, $context['plays']),
            default => true,
        };
    }

    /** @return array{has_winner: bool, version: string}|null */
    public static function pollResult(Poll $original): ?array
    {
        if ($original->status !== 'closed' || $original->tie_break_for_poll_id !== null) {
            return null;
        }

        $original->load(['candidates', 'tieBreakPoll.candidates.game:id,name']);
        $counts = PollDecision::voteCountsWithTieBreaks(collect([$original]));
        $decision = PollDecision::resolve($original, $counts, tieBreakVoteCounts: $counts);
        $winner = $decision['winner_id'];
        $round = $original->tieBreakPoll;

        // Solo se anuncia un sorteo si hay finalistas con votos y sigue el empate.
        if ($winner === null) {
            if (! $decision['is_tied'] || $round === null) {
                return null;
            }

            $outcome = PollTieBreakOutcome::forOriginal($original, $counts);
            if (count($outcome['draw_game_ids'] ?? []) < 2) {
                return null;
            }
        }

        return [
            'has_winner' => $winner !== null,
            'version' => implode(':', [$original->meetup_slot, $round?->id, $winner ?? 'draw']),
        ];
    }

    // Las notas privadas no forman parte del aviso. El orden de los jugadores
    // en la consulta tampoco debe invalidar el mensaje.
    public static function playVersion(Play $play): string
    {
        $players = $play->players->sortBy('id')->map(fn ($player) => [
            $player->id, $player->name, (bool) data_get($player, 'pivot.is_winner'),
        ])->values()->all();

        return hash('sha256', json_encode([
            $play->game_id, $play->game->name ?? null, $play->team_result,
            $play->poll_id, $play->meetup_id, $players,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<int, string> $versions */
    private static function samePlays(Meetup $meetup, array $versions): bool
    {
        $plays = Play::query()->where('created_by', $meetup->created_by)
            ->whereKey(array_keys($versions))
            ->with(['game:id,name', 'players:id,name', 'poll.originalPoll'])
            ->get();

        if ($plays->isEmpty() || $plays->count() !== count($versions)) {
            return false;
        }

        foreach ($plays as $play) {
            $linked = $play->poll_id === null
                ? $meetup->skip_voting && $play->meetup_id === $meetup->id
                : $play->poll !== null && MeetupJourney::slotForPoll($meetup, $play->poll) !== null;

            if (! $linked || self::playVersion($play) !== $versions[$play->id]) {
                return false;
            }
        }

        return true;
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
