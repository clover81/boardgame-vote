<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Services\PollDeadlineSettler;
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

    public function handle(MeetupGuestNotifier $notifier, PollDeadlineSettler $settler): int
    {
        $reminded = $this->remind($notifier);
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
