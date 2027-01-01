<?php

namespace App\Actions\Availability;

use App\Models\AvailabilityPoll;
use App\Models\AvailabilityWindow;
use App\Models\User;
use App\Services\AvailabilityNotifier;
use App\Support\Availability\AvailabilityPollForm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia una consulta abierta o cerrada. Si cambian los días o su horario,
 * las franjas que quedan fuera se recortan y sube la revisión, para que un
 * formulario de invitado abierto con los días antiguos no guarde encima.
 *
 * @phpstan-import-type PollData from AvailabilityPollForm
 */
final class UpdateAvailabilityPoll
{
    public function __construct(private readonly AvailabilityNotifier $notifier) {}

    /** @param PollData $data */
    public function handle(User $user, int $pollId, array $data): AvailabilityPoll
    {
        return DB::transaction(function () use ($user, $pollId, $data) {
            $poll = AvailabilityPoll::query()
                ->whereKey($pollId)
                ->where('created_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($poll->status, ['open', 'closed'], true)) {
                throw ValidationException::withMessages(['name' => 'Esta consulta ya no se puede cambiar.']);
            }

            $keep = array_values($poll->participants()->whereNotNull('player_id')->pluck('player_id')->map(fn ($id) => (int) $id)->all());
            $players = CreateAvailabilityPoll::lockPlayers($user, $data['player_ids'], $keep);

            $changed = $this->syncWindows($poll, $data['windows']);
            $deadlineChanged = ! self::sameInstant($poll->responses_close_at, $data['responses_close_at']);

            $poll->fill([
                'name' => $data['name'],
                'description' => $data['description'],
                'min_duration_minutes' => $data['min_duration_minutes'],
                'responses_close_at' => $data['responses_close_at'],
            ]);

            if ($deadlineChanged) {
                $poll->reminder_sent_at = null;
                $poll->closed_notice_sent_at = null;
            }

            if ($changed) {
                $poll->revision++;
            }

            $poll->save();

            $added = SyncAvailabilityParticipants::sync($poll, $user, $players, $data['include_self']);
            if ($poll->status === 'open' && $added !== []) {
                $this->notifier->invited($poll, $added);
            }

            return $poll;
        });
    }

    /**
     * @param  list<array{date: string, start: string, end: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $windows
     */
    private function syncWindows(AvailabilityPoll $poll, array $windows): bool
    {
        $current = $poll->windows()->get()->keyBy(fn (AvailabilityWindow $window) => $window->local_date->toDateString());
        $wanted = collect($windows)->keyBy('date');
        $changed = false;

        foreach ($current as $date => $window) {
            if (! $wanted->has($date)) {
                $window->delete();
                $changed = true;
            }
        }

        foreach ($wanted as $date => $data) {
            $window = $current->get($date);

            if ($window === null) {
                $poll->windows()->create([
                    'local_date' => $date,
                    'start_time' => $data['start'],
                    'end_time' => $data['end'],
                    'starts_at' => $data['starts_at'],
                    'ends_at' => $data['ends_at'],
                ]);
                $changed = true;

                continue;
            }

            if ($window->starts_at->equalTo($data['starts_at']) && $window->ends_at->equalTo($data['ends_at'])) {
                continue;
            }

            $window->update([
                'start_time' => $data['start'],
                'end_time' => $data['end'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
            ]);
            $changed = true;

            // Lo que queda fuera del nuevo horario se recorta o se borra.
            $window->ranges()->where(fn ($query) => $query
                ->where('ends_at', '<=', $data['starts_at'])
                ->orWhere('starts_at', '>=', $data['ends_at']))->delete();
            $window->ranges()->where('starts_at', '<', $data['starts_at'])->update(['starts_at' => $data['starts_at']]);
            $window->ranges()->where('ends_at', '>', $data['ends_at'])->update(['ends_at' => $data['ends_at']]);
        }

        return $changed;
    }

    private static function sameInstant(?CarbonInterface $a, ?CarbonInterface $b): bool
    {
        return $a === null ? $b === null : ($b !== null && $a->equalTo($b));
    }
}
