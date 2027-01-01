<?php

namespace App\Actions\Availability;

use App\Actions\Meetups\CreateMeetup;
use App\Models\AvailabilityPoll;
use App\Models\AvailabilityWindow;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Support\Availability\AvailabilityPollForm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Convierte la opción elegida en una sesión ordinaria, en borrador. Una
 * consulta da como mucho una sesión: con la consulta bloqueada, si ya tiene
 * una se devuelve esa, y la clave de envío derivada de la consulta hace
 * que CreateMeetup tampoco pueda duplicarla.
 *
 * La disponibilidad no es asistencia: los invitados de la sesión empiezan
 * sin responder y confirman cuando el organizador la abre.
 */
final class ConvertAvailabilityToMeetup
{
    public function __construct(private readonly CreateMeetup $createMeetup) {}

    /**
     * @param  list<int>  $playerIds
     * @return array{Meetup, bool} la sesión y si se ha creado ahora
     */
    public function handle(User $user, int $pollId, int $windowId, CarbonImmutable $start, array $playerIds, string $name): array
    {
        return DB::transaction(function () use ($user, $pollId, $windowId, $start, $playerIds, $name) {
            $poll = AvailabilityPoll::query()
                ->whereKey($pollId)
                ->where('created_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($poll->meetup_id !== null && ($meetup = Meetup::query()->find($poll->meetup_id)) !== null) {
                return [$meetup, false];
            }

            if ($poll->status === 'cancelled') {
                throw ValidationException::withMessages(['option' => 'La consulta está cancelada.']);
            }

            $window = $poll->windows()->whereKey($windowId)->first();
            if (! $window instanceof AvailabilityWindow) {
                throw ValidationException::withMessages(['option' => 'Ese día ya no está en la consulta.']);
            }

            $offset = $start->getTimestamp() - $window->starts_at->getTimestamp();
            if ($offset < 0 || $start->greaterThanOrEqualTo($window->ends_at) || $offset % ($poll->slot_minutes * 60) !== 0) {
                throw ValidationException::withMessages(['option' => 'Esa hora no está en el horario del día.']);
            }

            if (! $start->isFuture()) {
                throw ValidationException::withMessages(['option' => 'Esa opción ya ha empezado. Elige otra.']);
            }

            // Solo participantes de la consulta con un jugador activo de la cuenta.
            $allowed = $poll->participants()->whereNotNull('player_id')->pluck('player_id')->map(fn ($id) => (int) $id)->all();
            $playerIds = array_values(array_unique($playerIds));
            $valid = Player::query()
                ->where('created_by', $user->id)
                ->where('is_active', true)
                ->whereIn('id', array_intersect($playerIds, $allowed))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($playerIds === [] || count($valid) !== count($playerIds)) {
                throw ValidationException::withMessages(['player_ids' => 'Revisa los invitados elegidos.']);
            }

            $local = $start->setTimezone(AvailabilityPollForm::TIMEZONE);
            $meetup = $this->createMeetup->handle($user->id, [
                'name' => $name,
                'starts_on' => $local->toDateString(),
                'first_game_time' => $local->format('H:i'),
                'has_second_game' => false,
                'second_game_time' => null,
                'has_dinner' => false,
                'dinner_time' => null,
                'description' => $poll->description,
                'response_deadline_at' => null,
                'notify_by_email' => true,
                'submission_key' => self::submissionKey($poll),
                'player_ids' => $valid,
            ], null);

            $poll->forceFill([
                'meetup_id' => $meetup->id,
                'status' => 'converted',
                'converted_at' => now(),
                'closed_at' => $poll->closed_at ?? now(),
            ])->save();

            return [$meetup, true];
        });
    }

    /** Siempre la misma para la misma consulta (UUID v5). */
    public static function submissionKey(AvailabilityPoll $poll): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'clover:availability:'.$poll->id.':'.$poll->public_token)->toString();
    }
}
