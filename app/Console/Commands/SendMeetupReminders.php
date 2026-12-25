<?php

namespace App\Console\Commands;

use App\Models\Meetup;
use App\Notifications\MeetupPlayPending;
use App\Services\AccountNotifier;
use App\Services\MeetupGuestNotifier;
use App\Support\MeetupPlayReminder;
use App\Support\ReminderSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recuerda a los invitados que aún no han confirmado que el plazo de la
 * sesión vence en unas horas. Cada sesión se recuerda una sola vez por
 * plazo: si el organizador lo cambia, se vuelve a avisar con el nuevo.
 *
 * El mismo día de la sesión, por la mañana, avisa a quien viene de la hora
 * y de a qué se juega. Una sola vez por día de sesión.
 *
 * El día siguiente, si falta registrar lo que se jugó, se lo recuerda al
 * organizador.
 */
class SendMeetupReminders extends Command
{
    /** Horas antes del fin del plazo en que sale el recordatorio. */
    public const HOURS_BEFORE_DEADLINE = 4;

    protected $signature = 'meetups:send-reminders';

    /** Hora local a la que sale el aviso del día (antes si se juega pronto). */
    public const DAY_REMINDER_TIME = '09:00';

    protected $description = 'Recuerda el plazo para confirmar a los pendientes y avisa a los confirmados el día de la sesión';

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

        $sent += $this->sendUndatedAttendanceReminders($notifier);
        $sent += $this->sendPlayReminders();

        $this->info("Sesiones recordadas: {$sent}");
        $this->info('Avisos del día: '.$this->sendDayReminders($notifier));

        return self::SUCCESS;
    }

    /** Sesiones sin plazo: se recuerda a quien no responde unos días antes. */
    private function sendUndatedAttendanceReminders(MeetupGuestNotifier $notifier): int
    {
        $sent = 0;

        Meetup::query()
            ->where('status', 'open')
            ->whereNull('attendance_reminder_sent_at')
            ->whereNull('response_deadline_at')
            ->where('starts_on', '>=', now()->subDay()->toDateString())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $meetupId) use ($notifier, &$sent): void {
                DB::transaction(function () use ($meetupId, $notifier, &$sent): void {
                    $meetup = Meetup::query()->whereKey($meetupId)->lockForUpdate()->first();
                    $at = $meetup !== null ? ReminderSchedule::attendanceAt($meetup) : null;

                    if ($meetup === null || $meetup->status !== 'open' || $meetup->attendance_reminder_sent_at !== null
                        || $at === null || now()->lessThan($at) || ! $meetup->acceptsResponses()) {
                        return;
                    }

                    $meetup->forceFill(['attendance_reminder_sent_at' => now()])->saveQuietly();
                    rescue(fn () => $notifier->attendanceReminder($meetup));
                    $sent++;
                });
            });

        return $sent;
    }

    private function sendPlayReminders(): int
    {
        $sent = 0;

        Meetup::query()
            ->whereIn('status', ['open', 'closed'])
            ->whereNull('play_reminder_sent_at')
            ->whereBetween('starts_on', [
                now()->subDays(MeetupPlayReminder::MAX_DAYS_AFTER + 1)->toDateString(),
                now()->toDateString(),
            ])
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $meetupId) use (&$sent): void {
                DB::transaction(function () use ($meetupId, &$sent): void {
                    $meetup = Meetup::query()->whereKey($meetupId)->with('creator')->lockForUpdate()->first();

                    if ($meetup === null || ! in_array($meetup->status, ['open', 'closed'], true)
                        || $meetup->play_reminder_sent_at !== null || ! MeetupPlayReminder::due($meetup)) {
                        return;
                    }

                    // Se marca aunque no falte nada: así no se vuelve a mirar.
                    $meetup->forceFill(['play_reminder_sent_at' => now()])->saveQuietly();
                    $content = MeetupPlayReminder::content($meetup);

                    if ($content === null) {
                        return;
                    }

                    $push = [...$content, 'tag' => 'meetup-play-'.$meetup->id];
                    DB::afterCommit(fn () => rescue(fn () => AccountNotifier::send(
                        $meetup->creator,
                        $push,
                        new MeetupPlayPending((int) $meetup->id),
                    )));
                    $sent++;
                });
            });

        return $sent;
    }

    private function sendDayReminders(MeetupGuestNotifier $notifier): int
    {
        $sent = 0;

        // Cada sesión tiene su zona horaria: se afina al bloquearla.
        Meetup::query()
            ->whereIn('status', ['open', 'closed'])
            ->whereNull('day_reminder_sent_at')
            ->whereBetween('starts_on', [now()->subDay()->toDateString(), now()->addDay()->toDateString()])
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $meetupId) use ($notifier, &$sent): void {
                DB::transaction(function () use ($meetupId, $notifier, &$sent): void {
                    $meetup = Meetup::query()->whereKey($meetupId)->lockForUpdate()->first();

                    if ($meetup === null || ! in_array($meetup->status, ['open', 'closed'], true)
                        || $meetup->day_reminder_sent_at !== null || ! self::dayReminderDue($meetup)) {
                        return;
                    }

                    $meetup->forceFill(['day_reminder_sent_at' => now()])->saveQuietly();
                    rescue(fn () => $notifier->dayReminder($meetup));
                    $sent++;
                });
            });

        return $sent;
    }

    /**
     * Es el día de la sesión, ya son las 9:00 (o dos horas antes de la
     * primera partida, si es antes) y aún no ha empezado la última.
     */
    public static function dayReminderDue(Meetup $meetup): bool
    {
        $zone = $meetup->timezone ?: 'Europe/Madrid';
        $now = CarbonImmutable::now($zone);
        $day = $meetup->starts_on->toDateString();

        if ($now->toDateString() !== $day) {
            return false;
        }

        $at = fn (string $time) => CarbonImmutable::createFromFormat('!Y-m-d H:i', $day.' '.substr($time, 0, 5), $zone);
        $times = array_map($at, array_filter([
            $meetup->first_game_time,
            $meetup->has_second_game ? $meetup->second_game_time : null,
        ]));

        $from = $at(self::DAY_REMINDER_TIME);
        if ($times !== []) {
            $from = min($from, max(min($times)->subHours(2), $at('07:00')));
        }
        $until = $times !== [] ? max($times) : $at('13:00');

        return $now->greaterThanOrEqualTo($from) && $now->lessThan($until);
    }
}
