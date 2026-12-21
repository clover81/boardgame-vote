<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Poll;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las sesiones a las que está invitado un jugador: la que abrir al arrancar
 * la app y la primera en la que tiene algo pendiente.
 */
class PlayerInvitations
{
    /** Candidatas leídas por consulta al buscar la sesión que abrir. */
    private const CHUNK = 5;

    /**
     * La primera sesión por delante en la que tiene algo pendiente: confirmar
     * la asistencia o votar.
     */
    public static function pending(int $playerId): ?MeetupInvitation
    {
        $now = now()->toImmutable();
        $upcoming = MeetupInvitation::query()
            ->select('meetup_invitations.*')
            ->join('meetups', 'meetups.id', '=', 'meetup_invitations.meetup_id')
            ->where('meetup_invitations.player_id', $playerId)
            ->whereIn('meetups.status', ['open', 'closed'])
            ->where('meetups.starts_on', '>=', $now->subDay()->toDateString())
            ->orderBy('meetups.starts_on')
            ->orderBy('meetups.id')
            ->with('meetup');

        $ahead = fn (MeetupInvitation $guest): bool => $guest->meetup !== null
            && $guest->meetup->starts_on->toDateString() >= $now->setTimezone($guest->meetup->timezone ?: 'Europe/Madrid')->toDateString();

        return self::firstPending($upcoming, $ahead, $playerId);
    }

    /**
     * La sesión que más le sirve al abrir la app: la de hoy; si no, la
     * próxima en la que tiene algo pendiente (confirmar o votar); si no, la
     * próxima; y si no hay ninguna por delante, la última celebrada.
     *
     * Cada criterio lee sus candidatas en bloques pequeños y se detiene en
     * la primera válida: nunca se carga todo el historial, y un límite fijo
     * tampoco puede dejar fuera la buena. «Hoy» depende de la zona horaria
     * de cada sesión, así que la base de datos filtra con un día de margen
     * y el corte exacto se hace después, bloque a bloque.
     *
     * @return array{Meetup, MeetupInvitation}|null
     */
    public static function latest(int $playerId, ?int $ownerId = null): ?array
    {
        $query = fn () => MeetupInvitation::query()
            ->select('meetup_invitations.*')
            ->join('meetups', 'meetups.id', '=', 'meetup_invitations.meetup_id')
            ->where('meetup_invitations.player_id', $playerId)
            ->when($ownerId !== null, fn (Builder $q) => $q->where('meetups.created_by', $ownerId))
            ->whereIn('meetups.status', ['open', 'closed'])
            ->with('meetup');
        // El límite exclusivo incluye todo el día de margen, incluso cuando
        // SQLite guarda la fecha con la hora de medianoche.
        $now = now()->toImmutable();
        $upperBound = $now->addDays(2)->toDateString();
        $upcoming = fn () => $query()
            ->where('meetups.starts_on', '>=', $now->subDay()->toDateString())
            ->orderBy('meetups.starts_on')
            ->orderBy('meetups.id');

        $day = fn (MeetupInvitation $guest): string => $guest->meetup->starts_on->toDateString();
        $today = fn (MeetupInvitation $guest): string => $now->setTimezone($guest->meetup->timezone ?: 'Europe/Madrid')->toDateString();
        $ahead = fn (MeetupInvitation $guest): bool => $guest->meetup !== null && $day($guest) >= $today($guest);

        // 1. La de hoy.
        $chosen = self::firstMatching(
            $upcoming()->where('meetups.starts_on', '<', $upperBound),
            fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) === $today($guest),
        );

        // 2. La primera con algo pendiente, sea confirmar o votar.
        $chosen ??= self::firstPending($upcoming(), $ahead, $playerId);

        // 3. La próxima; 4. la última celebrada.
        $chosen ??= self::firstMatching($upcoming(), $ahead)
            ?? self::firstMatching(
                $query()
                    ->where('meetups.starts_on', '<', $upperBound)
                    ->orderByDesc('meetups.starts_on')
                    ->orderByDesc('meetups.id'),
                fn (MeetupInvitation $guest) => $guest->meetup !== null && $day($guest) < $today($guest),
            );

        return $chosen === null ? null : [$chosen->meetup, $chosen];
    }

    /**
     * La primera fila, en el orden de la consulta, que cumple la condición.
     * Se lee por bloques y se para en cuanto aparece: lo normal es una sola
     * consulta, y las descartadas nunca ocultan a las siguientes.
     *
     * @param  Builder<MeetupInvitation>  $query
     * @param  Closure(MeetupInvitation): bool  $accept
     */
    private static function firstMatching(Builder $query, Closure $accept): ?MeetupInvitation
    {
        return $query->lazy(self::CHUNK)->first($accept);
    }

    /**
     * Asistencia y voto comparten el orden de fecha e identificador.
     * La subconsulta incluye los desempates sin traer a PHP una lista
     * de todas las votaciones pendientes del jugador.
     *
     * @param  Builder<MeetupInvitation>  $upcoming
     * @param  Closure(MeetupInvitation): bool  $ahead
     */
    private static function firstPending(Builder $upcoming, Closure $ahead, int $playerId): ?MeetupInvitation
    {
        $pendingVotes = Poll::query()
            ->leftJoin('polls as original', 'original.id', '=', 'polls.tie_break_for_poll_id')
            ->where('polls.status', 'open')
            ->whereHas('participants', fn (Builder $q) => $q->where('player_id', $playerId)->whereDoesntHave('votes'))
            ->selectRaw('coalesce(original.meetup_id, polls.meetup_id)');

        $upcoming->where(function (Builder $pending) use ($pendingVotes) {
            $pending->where(function (Builder $attendance) {
                $attendance->where('meetups.status', 'open')
                    ->whereNull('meetup_invitations.responded_at')
                    ->where(fn (Builder $q) => $q->whereNull('meetups.response_deadline_at')
                        ->orWhere('meetups.response_deadline_at', '>', now()));
            })->orWhere(fn (Builder $vote) => $vote->where('meetups.skip_voting', false)
                ->whereIn('meetups.id', $pendingVotes));
        });

        return self::firstMatching(
            $upcoming,
            fn (MeetupInvitation $guest) => $ahead($guest)
                && (($guest->responded_at === null && $guest->meetup->acceptsResponses())
                    || MeetupJourney::forGuest($guest->meetup, $guest)->votePending()),
        );
    }
}
