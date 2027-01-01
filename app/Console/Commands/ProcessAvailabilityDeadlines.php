<?php

namespace App\Console\Commands;

use App\Models\AvailabilityPoll;
use App\Services\AvailabilityNotifier;
use App\Support\Availability\AvailabilityPollPresenter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Plazos de las consultas de disponibilidad:
 *  - 24 horas antes, recuerda a quien no ha respondido (una vez);
 *  - al vencer, la cierra y avisa al organizador con la mejor opción.
 */
class ProcessAvailabilityDeadlines extends Command
{
    public const HOURS_BEFORE_DEADLINE = 24;

    protected $signature = 'availability:process-deadlines';

    protected $description = 'Recuerda y cierra las consultas de disponibilidad cuyo plazo vence';

    public function handle(AvailabilityNotifier $notifier): int
    {
        $reminded = 0;
        $closed = 0;

        AvailabilityPoll::query()
            ->where('status', 'open')
            ->whereNull('reminder_sent_at')
            ->where('responses_close_at', '>', now())
            ->where('responses_close_at', '<=', now()->addHours(self::HOURS_BEFORE_DEADLINE))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use ($notifier, &$reminded): void {
                DB::transaction(function () use ($id, $notifier, &$reminded): void {
                    $poll = AvailabilityPoll::query()->whereKey($id)->lockForUpdate()->first();
                    // El plazo pudo cambiar desde la primera consulta.
                    if ($poll === null || $poll->status !== 'open' || $poll->reminder_sent_at !== null
                        || $poll->responses_close_at === null || ! $poll->responses_close_at->isFuture()
                        || $poll->responses_close_at->greaterThan(now()->addHours(self::HOURS_BEFORE_DEADLINE))) {
                        return;
                    }

                    $poll->forceFill(['reminder_sent_at' => now()])->save();
                    rescue(fn () => $notifier->reminder($poll));
                    $reminded++;
                });
            });

        AvailabilityPoll::query()
            ->where('status', 'open')
            ->whereNotNull('responses_close_at')
            ->where('responses_close_at', '<=', now())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use ($notifier, &$closed): void {
                DB::transaction(function () use ($id, $notifier, &$closed): void {
                    $poll = AvailabilityPoll::query()->whereKey($id)->lockForUpdate()->first();
                    if ($poll === null || $poll->status !== 'open'
                        || $poll->responses_close_at === null || $poll->responses_close_at->isFuture()) {
                        return;
                    }

                    $poll->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_notice_sent_at' => now()])->save();
                    rescue(fn () => $notifier->closedByDeadline($poll, (new AvailabilityPollPresenter($poll))->bestLabel()));
                    $closed++;
                });
            });

        $this->info("Recordatorios: {$reminded} · Cerradas: {$closed}");

        return self::SUCCESS;
    }
}
