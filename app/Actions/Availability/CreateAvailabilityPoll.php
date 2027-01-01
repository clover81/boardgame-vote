<?php

namespace App\Actions\Availability;

use App\Models\AvailabilityPoll;
use App\Models\Player;
use App\Models\User;
use App\Services\AvailabilityNotifier;
use App\Support\Availability\AvailabilityPollForm;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea una consulta con sus días e invitados. Un reenvío del mismo
 * formulario (misma clave) devuelve la consulta ya creada.
 *
 * @phpstan-import-type PollData from AvailabilityPollForm
 */
final class CreateAvailabilityPoll
{
    public function __construct(private readonly AvailabilityNotifier $notifier) {}

    /** @param PollData $data */
    public function handle(User $user, array $data): AvailabilityPoll
    {
        $find = fn () => AvailabilityPoll::query()
            ->where('created_by', $user->id)
            ->where('submission_key', $data['submission_key'])
            ->first();

        if ($existing = $find()) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user, $data) {
                $players = self::lockPlayers($user, $data['player_ids']);

                $poll = AvailabilityPoll::create([
                    'created_by' => $user->id,
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'timezone' => AvailabilityPollForm::TIMEZONE,
                    'min_duration_minutes' => $data['min_duration_minutes'],
                    'responses_close_at' => $data['responses_close_at'],
                    'submission_key' => $data['submission_key'],
                ]);

                $poll->windows()->createMany(array_map(fn (array $window) => [
                    'local_date' => $window['date'],
                    'start_time' => $window['start'],
                    'end_time' => $window['end'],
                    'starts_at' => $window['starts_at'],
                    'ends_at' => $window['ends_at'],
                ], $data['windows']));

                SyncAvailabilityParticipants::sync($poll, $user, $players, $data['include_self']);
                $this->notifier->invited($poll, array_values($poll->participants()->pluck('id')->map(fn ($id) => (int) $id)->all()));

                return $poll;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $find() ?? throw $exception;
        }
    }

    /**
     * Jugadores activos de la cuenta, bloqueados hasta terminar.
     *
     * @param  list<int>  $ids
     * @param  list<int>  $keep  inactivos que ya estaban y pueden seguir
     * @return Collection<int, Player>
     */
    public static function lockPlayers(User $user, array $ids, array $keep = []): Collection
    {
        $players = Player::query()
            ->where('created_by', $user->id)
            ->whereIn('id', $ids)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $keep))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($players->count() !== count($ids)) {
            throw ValidationException::withMessages(['player_ids' => 'Revisa las personas elegidas.']);
        }

        return $players;
    }
}
