<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Notifications\PollDeadlinePassedWithoutVotes;
use App\Services\AccountNotifier;
use App\Services\MeetupGuestNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Plazos de las votaciones:
 *  - 4 horas antes, recuerda a quien no ha votado (votaciones de quedadas);
 *  - al vencer, cierra la votación si hay algún voto completo y avisa del
 *    resultado; si nadie ha votado, la deja abierta y avisa al organizador.
 */
class ProcessPollDeadlines extends Command
{
    public const HOURS_BEFORE_DEADLINE = 4;

    protected $signature = 'polls:process-deadlines';

    protected $description = 'Recuerda y cierra las votaciones cuyo plazo para votar vence';

    public function handle(MeetupGuestNotifier $notifier): int
    {
        $reminded = $this->remind($notifier);
        [$closed, $stalled] = $this->closeExpired($notifier);

        $this->info("Recordatorios: {$reminded} · Cerradas: {$closed} · Sin votos: {$stalled}");

        return self::SUCCESS;
    }

    private function remind(MeetupGuestNotifier $notifier): int
    {
        $count = 0;

        Poll::query()
            ->where('status', 'open')
            ->whereNull('voting_reminder_sent_at')
            ->where('voting_deadline_at', '>', now())
            ->where('voting_deadline_at', '<=', now()->addHours(self::HOURS_BEFORE_DEADLINE))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $pollId) use ($notifier, &$count): void {
                DB::transaction(function () use ($pollId, $notifier, &$count): void {
                    $poll = Poll::query()->whereKey($pollId)->lockForUpdate()->first();
                    if ($poll === null || $poll->status !== 'open' || $poll->voting_reminder_sent_at !== null) {
                        return;
                    }

                    $poll->forceFill(['voting_reminder_sent_at' => now()])->saveQuietly();
                    rescue(fn () => $notifier->votingReminder($poll));
                    $count++;
                });
            });

        return $count;
    }

    /** @return array{int, int} */
    private function closeExpired(MeetupGuestNotifier $notifier): array
    {
        $closed = 0;
        $stalled = 0;

        Poll::query()
            ->where('status', 'open')
            ->where('voting_deadline_at', '<=', now())
            ->whereNull('voting_deadline_notified_at')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $pollId) use ($notifier, &$closed, &$stalled): void {
                DB::transaction(function () use ($pollId, $notifier, &$closed, &$stalled): void {
                    // Mismo bloqueo que el guardado de votos y el cierre manual.
                    $poll = Poll::query()->lockForUpdate()->find($pollId);
                    if ($poll === null || $poll->status !== 'open' || $poll->voting_deadline_at === null
                        || $poll->voting_deadline_at->isFuture()) {
                        return;
                    }

                    $required = $poll->requiredVoteCount($poll->candidates()->count());
                    $hasVotes = $required > 0 && $poll->participants()->withCompletedVote($required)->exists();

                    if ($hasVotes) {
                        $poll->update(['status' => 'closed']);
                        rescue(fn () => $notifier->pollDecided($poll, byDeadline: true));
                        $closed++;

                        return;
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
                    $stalled++;
                });
            });

        return [$closed, $stalled];
    }
}
