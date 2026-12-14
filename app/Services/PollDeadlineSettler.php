<?php

namespace App\Services;

use App\Models\Poll;
use App\Notifications\PollDeadlinePassedWithoutVotes;
use Illuminate\Support\Facades\DB;

/**
 * Qué pasa cuando vence el plazo para votar:
 *  - si alguien ha votado del todo, la votación se cierra y se avisa
 *    del resultado;
 *  - si nadie ha votado, sigue abierta (sin ganador no hay nada que
 *    cerrar) y se avisa una vez al organizador para que decida.
 *
 * Lo aplica el proceso programado y también el guardado de un voto que
 * llega después del plazo, para que el plazo valga al minuto exacto.
 * Hay que llamarlo dentro de una transacción con la votación bloqueada.
 */
final class PollDeadlineSettler
{
    public function __construct(private MeetupGuestNotifier $notifier) {}

    /** @return 'closed'|'stalled'|null null si el plazo no le afecta todavía */
    public function settle(Poll $poll): ?string
    {
        if ($poll->status !== 'open' || $poll->voting_deadline_at === null
            || $poll->voting_deadline_at->isFuture()
            || $poll->voting_deadline_notified_at !== null) {
            return null;
        }

        $required = $poll->requiredVoteCount($poll->candidates()->count());
        $hasVotes = $required > 0 && $poll->participants()->withCompletedVote($required)->exists();

        if ($hasVotes) {
            $poll->update(['status' => 'closed']);
            rescue(fn () => $this->notifier->pollDecided($poll, byDeadline: true));

            return 'closed';
        }

        $poll->forceFill(['voting_deadline_notified_at' => now()])->saveQuietly();
        $creator = $poll->creator;
        $push = [
            'title' => 'Plazo vencido sin votos',
            'body' => $poll->name.' · sigue abierta hasta que decidas qué hacer',
            'url' => route('polls.show', $poll->id),
            'tag' => 'poll-deadline-'.$poll->id,
        ];
        DB::afterCommit(fn () => rescue(fn () => AccountNotifier::send(
            $creator,
            $push,
            new PollDeadlinePassedWithoutVotes($poll->id, $poll->name),
        )));

        return 'stalled';
    }
}
