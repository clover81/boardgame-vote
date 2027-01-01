<?php

namespace App\Support\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\Player;
use App\Models\User;
use App\Services\AvailabilityNotifier;
use App\Services\GroupStatisticsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consultas de «Buscar fecha entre todos».
 *
 * - Pendientes (Inicio y Sesiones, con un tope para que quepan): las que
 *   organiza la cuenta y aún pueden acabar en sesión (abiertas o cerradas
 *   con algún día por delante) y, para un amigo con cuenta, las abiertas
 *   a las que le han invitado.
 * - Todas (página de consultas): las pendientes sin tope y el historial:
 *   convertidas, canceladas y las que ya no tienen días por delante.
 *
 * Sin cálculo de coincidencias: unas pocas consultas por lista.
 */
final class AvailabilityPollList
{
    public const HOME_ORGANIZING = 6;

    public const HOME_INVITED = 5;

    /**
     * @return array{organizing: list<array<string, mixed>>, invited: list<array<string, mixed>>, more: int, all_url: string, any: bool}
     */
    public static function forUser(User $user): array
    {
        $player = app(GroupStatisticsService::class)->linkedPlayer($user);
        $organizing = self::organizingQuery($user);
        $invited = self::invitedQuery($player);

        $hidden = max(0, $organizing->count() - self::HOME_ORGANIZING)
            + ($invited === null ? 0 : max(0, $invited->count() - self::HOME_INVITED));

        return [
            'organizing' => self::organizing((clone $organizing)->take(self::HOME_ORGANIZING)),
            'invited' => $invited === null ? [] : self::invited((clone $invited)->take(self::HOME_INVITED)),
            // Cuántas pendientes no caben aquí: se ven todas en la página de consultas.
            'more' => $hidden,
            'all_url' => route('availability.index', absolute: false),
            // Alguna consulta, pendiente o en el historial: Sesiones enlaza a todas.
            'any' => AvailabilityPoll::query()->where('created_by', $user->id)->exists()
                || ($player !== null && AvailabilityParticipant::query()->where('player_id', $player->id)->where('is_organizer', false)
                    ->whereHas('poll', fn (Builder $query) => $query->where('created_by', $player->created_by))->exists()),
        ];
    }

    /**
     * @return array{organizing: list<array<string, mixed>>, invited: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    public static function all(User $user): array
    {
        $player = app(GroupStatisticsService::class)->linkedPlayer($user);
        $invited = self::invitedQuery($player);

        return [
            'organizing' => self::organizing(self::organizingQuery($user)),
            'invited' => $invited === null ? [] : self::invited($invited),
            'history' => self::history($user, $player),
        ];
    }

    /** @return Builder<AvailabilityPoll> */
    private static function organizingQuery(User $user): Builder
    {
        return AvailabilityPoll::query()
            ->where('created_by', $user->id)
            ->whereIn('status', ['open', 'closed'])
            ->whereHas('windows', fn (Builder $query) => $query->where('ends_at', '>', now()))
            ->latest('id');
    }

    /** @return Builder<AvailabilityParticipant>|null */
    private static function invitedQuery(?Player $player): ?Builder
    {
        if ($player === null) {
            return null;
        }

        return AvailabilityParticipant::query()
            ->where('player_id', $player->id)
            ->where('is_organizer', false)
            ->whereHas('poll', fn (Builder $query) => $query
                ->where('created_by', $player->created_by)
                ->acceptingResponses())
            ->latest('id');
    }

    /**
     * @param  Builder<AvailabilityPoll>  $query
     * @return list<array<string, mixed>>
     */
    private static function organizing(Builder $query): array
    {
        return array_values($query
            ->withCount([
                'participants as total',
                'participants as responded' => fn (Builder $query) => $query->whereNotNull('responded_at'),
                'participants as self_pending' => fn (Builder $query) => $query->where('is_organizer', true)->whereNull('responded_at'),
            ])
            ->with('windows')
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

    /**
     * @param  Builder<AvailabilityParticipant>  $query
     * @return list<array<string, mixed>>
     */
    private static function invited(Builder $query): array
    {
        return array_values($query
            ->with(['poll.creator:id,name', 'poll.windows'])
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

    /**
     * Historial, de la más reciente a la más antigua: lo que organizó la
     * cuenta y ya no está pendiente, y las consultas ajenas en las que
     * participó (sin las canceladas: su enlace ya no abre nada).
     *
     * @return list<array<string, mixed>>
     */
    private static function history(User $user, ?Player $player): array
    {
        $own = AvailabilityPoll::query()
            ->where('created_by', $user->id)
            ->where(fn (Builder $query) => $query
                ->whereIn('status', ['converted', 'cancelled'])
                ->orWhereDoesntHave('windows', fn (Builder $windows) => $windows->where('ends_at', '>', now())))
            ->with('windows')
            ->get()
            ->map(fn (AvailabilityPoll $poll) => self::historyItem($poll, route('availability.show', $poll, false), null));

        $theirs = $player === null ? collect() : AvailabilityParticipant::query()
            ->where('player_id', $player->id)
            ->where('is_organizer', false)
            ->whereHas('poll', fn (Builder $query) => $query
                ->where('created_by', $player->created_by)
                ->where('status', '!=', 'cancelled')
                // Todo lo que ya no acepta respuestas: lo contrario de acceptingResponses().
                ->where(fn (Builder $past) => $past
                    ->where('status', '!=', 'open')
                    ->orWhere('responses_close_at', '<=', now())
                    ->orWhereDoesntHave('windows', fn (Builder $windows) => $windows->where('ends_at', '>', now()))))
            ->with(['poll.creator:id,name', 'poll.windows'])
            ->get()
            ->map(fn (AvailabilityParticipant $participant) => self::historyItem(
                $participant->poll,
                route('group.availability', $participant->availability_poll_id, false),
                $participant->poll->creator->name ?? null,
            ));

        return array_values($own->concat($theirs)->sortByDesc('sort')->map(function (array $item) {
            unset($item['sort']);

            return $item;
        })->all());
    }

    /** @return array<string, mixed> */
    private static function historyItem(AvailabilityPoll $poll, string $url, ?string $organizer): array
    {
        return [
            'id' => $poll->id,
            'name' => $poll->name,
            'organizer' => $organizer,
            'days' => ucfirst(AvailabilityNotifier::dayRange($poll)),
            'status' => match ($poll->status) {
                'converted' => 'converted',
                'cancelled' => 'cancelled',
                default => 'closed',
            },
            'url' => $url,
            'sort' => ($poll->converted_at ?? $poll->closed_at ?? $poll->updated_at)?->getTimestamp() ?? 0,
        ];
    }
}
