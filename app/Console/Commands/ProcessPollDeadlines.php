<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Services\PollDeadlineSettler;
use App\Support\ReminderSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Plazos de las votaciones:
 *  - 4 horas antes, recuerda a quien no ha votado (votaciones de sesiones);
 *    sin plazo, un día después de abrirla (o antes si la sesión es antes);
 *  - al vencer, cierra la votación si hay algún voto completo y avisa del
 *    resultado; si nadie ha votado, la deja abierta y avisa al organizador.
 */
class ProcessPollDeadlines extends Command
{
    public const HOURS_BEFORE_DEADLINE = 4;

    protected $signature = 'polls:process-deadlines';

    protected $description = 'Recuerda y cierra las votaciones cuyo plazo para votar vence';

    public function handle(MeetupGuestNotifier $notifier, PollDeadlineSettler $settler): int
    {
        $reminded = $this->remind($notifier) + $this->remindUndated($notifier);
        [$closed, $stalled] = $this->closeExpired($settler);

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
                    // El organizador pudo mover el plazo desde la primera consulta.
                    if ($poll === null || $poll->status !== 'open' || $poll->voting_reminder_sent_at !== null
                        || $poll->voting_deadline_at === null
                        || ! $poll->voting_deadline_at->isFuture()
                        || $poll->voting_deadline_at->greaterThan(now()->addHours(self::HOURS_BEFORE_DEADLINE))) {
                        return;
                    }

                    $poll->forceFill(['voting_reminder_sent_at' => now()])->saveQuietly();
                    rescue(fn () => $notifier->votingReminder($poll));
                    $count++;
                });
            });

        return $count;
    }

    private function remindUndated(MeetupGuestNotifier $notifier): int
    {
        $count = 0;

        Poll::query()
            ->where('status', 'open')
            ->whereNull('voting_reminder_sent_at')
            ->whereNull('voting_deadline_at')
            ->whereNotNull('opened_at')
            ->where(fn ($query) => $query->whereNotNull('meetup_id')->orWhereNotNull('tie_break_for_poll_id'))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $pollId) use ($notifier, &$count): void {
                DB::transaction(function () use ($pollId, $notifier, &$count): void {
                    $poll = Poll::query()->whereKey($pollId)->lockForUpdate()->first();
                    if ($poll === null) {
                        return;
                    }

                    $meetup = ($poll->tie_break_for_poll_id !== null ? $poll->originalPoll : $poll)?->meetup;

                    if ($meetup === null || $poll->status !== 'open' || $poll->voting_reminder_sent_at !== null
                        || ! in_array($meetup->status, ['open', 'closed'], true)) {
                        return;
                    }

                    $at = ReminderSchedule::votingAt($poll, $meetup);
                    if ($at === null || now()->lessThan($at)) {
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
    private function closeExpired(PollDeadlineSettler $settler): array
    {
        $closed = 0;
        $stalled = 0;

        Poll::query()
            ->where('status', 'open')
            ->where('voting_deadline_at', '<=', now())
            ->whereNull('voting_deadline_notified_at')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $pollId) use ($settler, &$closed, &$stalled): void {
                DB::transaction(function () use ($pollId, $settler, &$closed, &$stalled): void {
                    // Mismo bloqueo que el guardado de votos y el cierre manual.
                    $poll = Poll::query()->lockForUpdate()->find($pollId);

                    match ($poll === null ? null : $settler->settle($poll)) {
                        'closed' => $closed++,
                        'stalled' => $stalled++,
                        default => null,
                    };
                });
            });

        return [$closed, $stalled];
    }
}
