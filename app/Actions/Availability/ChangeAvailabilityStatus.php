<?php

namespace App\Actions\Availability;

use App\Models\AvailabilityPoll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cerrar, reabrir o cancelar una consulta, con la consulta bloqueada para
 * no cruzarse con un guardado ni con la conversión en sesión.
 */
final class ChangeAvailabilityStatus
{
    public function close(User $user, int $pollId): AvailabilityPoll
    {
        return $this->change($user, $pollId, ['open'], function (AvailabilityPoll $poll) {
            $poll->forceFill(['status' => 'closed', 'closed_at' => now()]);
        });
    }

    public function reopen(User $user, int $pollId): AvailabilityPoll
    {
        return $this->change($user, $pollId, ['closed'], function (AvailabilityPoll $poll) {
            // Sin días por delante no hay nada que responder: reabrirla la
            // dejaría «abierta» sin aceptar respuestas.
            if (! $poll->hasUpcomingWindows()) {
                throw ValidationException::withMessages(['status' => 'Todos los días de la consulta ya han pasado. Edítala para proponer días nuevos.']);
            }

            // Un plazo vencido se quita: si no, volvería a cerrarse enseguida.
            $expired = $poll->responses_close_at !== null && ! $poll->responses_close_at->isFuture();
            $poll->forceFill([
                'status' => 'open',
                'closed_at' => null,
                'closed_notice_sent_at' => null,
                ...($expired ? ['responses_close_at' => null, 'reminder_sent_at' => null] : []),
            ]);
        });
    }

    public function cancel(User $user, int $pollId): AvailabilityPoll
    {
        return $this->change($user, $pollId, ['open', 'closed'], function (AvailabilityPoll $poll) {
            $poll->forceFill(['status' => 'cancelled', 'closed_at' => $poll->closed_at ?? now()]);
        });
    }

    /**
     * @param  list<string>  $from
     * @param  \Closure(AvailabilityPoll): void  $apply
     */
    private function change(User $user, int $pollId, array $from, \Closure $apply): AvailabilityPoll
    {
        return DB::transaction(function () use ($user, $pollId, $from, $apply) {
            $poll = AvailabilityPoll::query()
                ->whereKey($pollId)
                ->where('created_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($poll->effectiveStatus(), $from, true)) {
                throw ValidationException::withMessages(['status' => 'La consulta ya ha cambiado. Recarga la página.']);
            }

            $apply($poll);
            $poll->save();

            return $poll;
        });
    }
}
