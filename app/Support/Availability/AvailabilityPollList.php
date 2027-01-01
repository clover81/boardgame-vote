<?php

namespace App\Support\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\User;
use App\Services\AvailabilityNotifier;
use App\Services\GroupStatisticsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consultas de disponibilidad pendientes, para Inicio y Sesiones: las que
 * organiza la cuenta (abiertas o cerradas sin sesión aún) y, para un amigo
 * con cuenta, las abiertas a las que le han invitado. Pocas consultas y
 * tres lecturas como mucho: sin cálculo de coincidencias aquí.
 */
final class AvailabilityPollList
{
    /** @return array{organizing: list<array<string, mixed>>, invited: list<array<string, mixed>>} */
    public static function forUser(User $user): array
    {
        return ['organizing' => self::organizing($user), 'invited' => self::invited($user)];
    }

    /** @return list<array<string, mixed>> */
    private static function organizing(User $user): array
    {
        return array_values(AvailabilityPoll::query()
            ->where('created_by', $user->id)
            ->whereIn('status', ['open', 'closed'])
            ->withCount([
                'participants as total',
                'participants as responded' => fn (Builder $query) => $query->whereNotNull('responded_at'),
                'participants as self_pending' => fn (Builder $query) => $query->where('is_organizer', true)->whereNull('responded_at'),
            ])
            ->with('windows')
            ->latest('id')
            ->take(6)
            ->get()
            ->map(fn (AvailabilityPoll $poll) => [
                'id' => $poll->id,
                'name' => $poll->name,
                'status' => $poll->effectiveStatus(),
                'days' => ucfirst(AvailabilityNotifier::dayRange($poll)),
                'closes' => $poll->status === 'open' ? AvailabilityNotifier::deadlineLine($poll) : null,
                'responded' => (int) $poll->getAttribute('responded'),
                'total' => (int) $poll->getAttribute('total'),
                'self_pending' => (int) $poll->getAttribute('self_pending') > 0 && $poll->acceptsResponses(),
                'url' => route('availability.show', $poll, false),
            ])
            ->all());
    }

    /** @return list<array<string, mixed>> */
    private static function invited(User $user): array
    {
        $player = app(GroupStatisticsService::class)->linkedPlayer($user);

        if ($player === null) {
            return [];
        }

        return array_values(AvailabilityParticipant::query()
            ->where('player_id', $player->id)
            ->where('is_organizer', false)
            ->whereHas('poll', fn (Builder $query) => $query
                ->where('created_by', $player->created_by)
                ->where('status', 'open')
                ->where(fn (Builder $deadline) => $deadline->whereNull('responses_close_at')->orWhere('responses_close_at', '>', now())))
            ->with(['poll.creator:id,name', 'poll.windows'])
            ->latest('id')
            ->take(5)
            ->get()
            ->map(fn (AvailabilityParticipant $participant) => [
                'id' => $participant->availability_poll_id,
                'name' => $participant->poll->name,
                'organizer' => $participant->poll->creator->name ?? null,
                'days' => ucfirst(AvailabilityNotifier::dayRange($participant->poll)),
                'closes' => AvailabilityNotifier::deadlineLine($participant->poll),
                'pending' => ! $participant->hasResponded(),
                'url' => route('group.availability', $participant->availability_poll_id, false),
            ])
            ->all());
    }
}
