<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Poll;

/**
 * Quien confirma cuando la votación de su partida ya está abierta entra en
 * ella: así no se queda sin elegir a qué va a jugar. Solo al pasar a «Sí»:
 * si el organizador lo dejó fuera, retocar otra respuesta no lo mete. Se respeta el mismo
 * límite de jugadores que al añadirlo a mano; si un candidato no lo admite,
 * el organizador lo ve como diferencia de asistencia y decide.
 */
final class MeetupLateJoin
{
    /**
     * Turnos que el invitado tiene confirmados ahora mismo; se lee antes de
     * guardar la respuesta nueva.
     *
     * @return list<int>
     */
    public static function confirmedSlots(MeetupInvitation $guest): array
    {
        if (! $guest->hasResponded()) {
            return [];
        }

        return array_values(array_filter(
            [1, 2],
            fn (int $slot) => $guest->getOriginal($slot === 2 ? 'second_game' : 'first_game') === 'yes',
        ));
    }

    /**
     * Llamar dentro de la transacción que guarda la respuesta, con la
     * sesión ya bloqueada.
     *
     * @param  list<int>  $before  Turnos que ya tenía confirmados.
     * @return list<int> Turnos en cuya votación se ha añadido.
     */
    public static function join(Meetup $meetup, MeetupInvitation $guest, array $before): array
    {
        if ($meetup->status === 'cancelled' || $meetup->skip_voting || $guest->player_id === null
            || ! $guest->player()->where('created_by', $meetup->created_by)->where('is_active', true)->exists()) {
            return [];
        }

        $joined = [];

        foreach ($meetup->has_second_game ? [1, 2] : [1] as $slot) {
            $poll = Poll::query()
                ->where('meetup_id', $meetup->id)
                ->where('meetup_slot', $slot)
                ->where('created_by', $meetup->created_by)
                ->where('status', 'open')
                ->whereNull('tie_break_for_poll_id')
                ->lockForUpdate()
                ->first();

            if (in_array($slot, $before, true)) {
                continue;
            }

            if ($poll === null || ! MeetupPollAttendance::isConfirmed($poll, $guest)
                || $poll->participants()->where('player_id', $guest->player_id)->exists()
                || PollCandidateCapacity::issues($poll, $poll->participants()->count() + 1)['message'] !== null) {
                continue;
            }

            $poll->participants()->create([
                'player_id' => $guest->player_id,
                'display_name' => $guest->display_name,
            ]);
            $joined[] = $slot;
        }

        return $joined;
    }

    /**
     * «la votación» o «la votación de la primera partida», para los avisos.
     *
     * @param  list<int>  $slots
     */
    public static function describe(Meetup $meetup, array $slots): ?string
    {
        if ($slots === []) {
            return null;
        }

        if (! $meetup->has_second_game) {
            return 'la votación';
        }

        return count($slots) === 2
            ? 'las votaciones de las dos partidas'
            : 'la votación de la '.mb_strtolower(MeetupPollSlots::name($slots[0]));
    }
}
