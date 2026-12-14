<?php

namespace App\Console\Commands;

use App\Models\Meetup;
use App\Services\MeetupGuestNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recuerda a los invitados que aún no han confirmado que el plazo de la
 * quedada vence en unas horas. Cada quedada se recuerda una sola vez por
 * plazo: si el organizador lo cambia, se vuelve a avisar con el nuevo.
 */
class SendMeetupReminders extends Command
{
    /** Horas antes del fin del plazo en que sale el recordatorio. */
    public const HOURS_BEFORE_DEADLINE = 4;

    protected $signature = 'meetups:send-reminders';

    protected $description = 'Recuerda a los invitados pendientes que el plazo para confirmar está a punto de vencer';

    public function handle(MeetupGuestNotifier $notifier): int
    {
        $sent = 0;

        Meetup::query()
            ->where('status', 'open')
            ->whereNull('attendance_reminder_sent_at')
            ->whereNotNull('response_deadline_at')
            ->where('response_deadline_at', '>', now())
            ->where('response_deadline_at', '<=', now()->addHours(self::HOURS_BEFORE_DEADLINE))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $meetupId) use ($notifier, &$sent): void {
                DB::transaction(function () use ($meetupId, $notifier, &$sent): void {
                    $meetup = Meetup::query()->whereKey($meetupId)->lockForUpdate()->first();

                    // Otro proceso pudo adelantarse o cambiar el estado, y el
                    // organizador pudo mover el plazo desde la primera consulta.
                    if ($meetup === null || $meetup->status !== 'open' || $meetup->attendance_reminder_sent_at !== null
                        || $meetup->response_deadline_at === null
                        || ! $meetup->response_deadline_at->isFuture()
                        || $meetup->response_deadline_at->greaterThan(now()->addHours(self::HOURS_BEFORE_DEADLINE))) {
                        return;
                    }

                    $meetup->forceFill(['attendance_reminder_sent_at' => now()])->saveQuietly();
                    rescue(fn () => $notifier->attendanceReminder($meetup));
                    $sent++;
                });
            });

        $this->info("Quedadas recordadas: {$sent}");

        return self::SUCCESS;
    }
}
