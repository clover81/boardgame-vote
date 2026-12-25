<?php

namespace App\Actions\Polls;

use App\Models\Poll;
use Illuminate\Support\Facades\DB;

/**
 * Elimina una votación propia sin destruir partidas ni otras votaciones por
 * accidente. Las votaciones con votos o fuera de borrador necesitan escribir
 * ELIMINAR. Si no se puede borrar, devuelve el motivo.
 */
final class DeletePoll
{
    public function handle(int $userId, Poll $poll, mixed $confirmation): ?string
    {
        return DB::transaction(function () use ($poll, $confirmation, $userId): ?string {
            $current = Poll::query()
                ->lockForUpdate()
                ->findOrFail($poll->id);

            abort_unless(
                (int) $current->created_by === $userId,
                403
            );

            if ($current->plays()->exists()) {
                return 'Esta votación tiene partidas registradas. No se ha eliminado.';
            }

            if ($current->secondGamePoll()->exists()) {
                return 'Primero debes eliminar la segunda partida de esta sesión.';
            }

            if ($current->tieBreakPoll()->exists()) {
                return 'Primero debes eliminar la ronda de desempate vinculada.';
            }

            // Comprobar también las partidas del origen de un
            // segundo juego o de una ronda de desempate.
            $relatedPolls = [];

            $relatedIds = array_unique(array_filter([
                $current->parent_poll_id,
                $current->tie_break_for_poll_id,
            ]));

            foreach ($relatedIds as $relatedId) {
                $related = Poll::query()
                    ->lockForUpdate()
                    ->find((int) $relatedId);

                if ($related === null) {
                    continue;
                }

                if ((int) $related->created_by !== $userId) {
                    return 'No puedes modificar una votación vinculada de otra cuenta.';
                }

                if (
                    $related->plays()->exists()
                    || $related->secondGamePoll()
                        ->whereHas('plays')
                        ->exists()
                ) {
                    return 'Esta votación pertenece a una sesión con partidas registradas.';
                }

                $relatedPolls[$related->id] = $related;
            }

            $hasVotes = $current->votes()->exists();

            if (
                ($current->status !== 'draft' || $hasVotes)
                && $confirmation !== 'ELIMINAR'
            ) {
                return 'Debes escribir ELIMINAR para confirmar el borrado definitivo.';
            }

            // Si se elimina un desempate sin partidas asociadas,
            // no puede quedar un sorteo apuntando a esa ronda.
            if ($current->tie_break_for_poll_id !== null) {
                $original = $relatedPolls[
                    $current->tie_break_for_poll_id
                ] ?? null;

                if ($original !== null) {
                    $original->update([
                        'tie_break_draw_winner_game_id' => null,
                        'tie_break_drawn_at' => null,
                    ]);
                }
            }

            // Los participantes, candidatos, votos y vínculos
            // con colecciones se eliminan mediante sus FK.
            // Los juegos, jugadores y partidas no se borran.
            $current->delete();

            return null;
        });
    }
}
