<?php

namespace App\Actions\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\AvailabilityRange;
use App\Models\AvailabilityWindow;
use App\Services\AvailabilityNotifier;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda la disponibilidad de un participante: sustituye todas sus franjas
 * de una vez (repetirlo da lo mismo). Las franjas llegan como índices de la
 * rejilla de cada día, así que no hay ambigüedad con el cambio de hora.
 *
 * Bajo bloqueo (consulta → participante) comprueba que sigue abierta, que
 * los días no han cambiado (revisión) y que nadie ha guardado antes desde
 * otro sitio (versión).
 */
final class SaveAvailability
{
    public const MAX_RANGES_PER_DAY = 12;

    public function __construct(private readonly AvailabilityNotifier $notifier) {}

    /**
     * @param  Closure(): array{AvailabilityPoll, AvailabilityParticipant}  $lock  bloquea y devuelve consulta y participante
     * @param  array{ranges?: mixed, unavailable?: mixed, version?: mixed, revision?: mixed}  $input
     */
    public function handle(Closure $lock, array $input, bool $byOrganizer): AvailabilityParticipant
    {
        $input = validator($input, [
            'ranges' => ['present', 'array', 'max:400'],
            'ranges.*' => ['required', 'array:window,from,to,state'],
            'ranges.*.window' => ['required', 'integer'],
            'ranges.*.from' => ['required', 'integer', 'min:0'],
            'ranges.*.to' => ['required', 'integer', 'gt:ranges.*.from'],
            'ranges.*.state' => ['required', 'in:'.implode(',', AvailabilityRange::STATES)],
            'unavailable' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:0'],
            'revision' => ['required', 'integer', 'min:1'],
        ])->validate();

        $unavailable = (bool) $input['unavailable'];
        if ($unavailable && $input['ranges'] !== []) {
            throw ValidationException::withMessages(['ranges' => 'Si no puedes ningún día, quita las franjas marcadas.']);
        }
        if (! $unavailable && $input['ranges'] === []) {
            throw ValidationException::withMessages(['ranges' => 'Marca alguna franja o indica que no puedes ningún día.']);
        }

        [$poll, $participant, $isFirst] = DB::transaction(function () use ($lock, $input, $unavailable, $byOrganizer) {
            [$poll, $participant] = $lock();

            if (! $poll->acceptsResponses()) {
                throw ValidationException::withMessages(['closed' => 'La consulta ya está cerrada.']);
            }

            if ((int) $input['revision'] !== $poll->revision) {
                throw ValidationException::withMessages(['revision' => 'Han cambiado los días u horarios. Revisa tus franjas y guarda de nuevo.']);
            }

            if ((int) $input['version'] !== $participant->version) {
                throw ValidationException::withMessages(['version' => 'Esta disponibilidad se ha guardado en otro sitio mientras tanto. Revisa y guarda de nuevo.']);
            }

            $rows = self::normalize($poll, $input['ranges']);
            $isFirst = $participant->responded_at === null;

            $participant->ranges()->delete();
            foreach ($rows as $row) {
                $participant->ranges()->create($row);
            }

            $participant->forceFill([
                'unavailable' => $unavailable,
                'responded_at' => now(),
                // Lo que el invitado marca él mismo deja de ser «respondido por el organizador».
                'answered_by_organizer' => $byOrganizer && ! $participant->is_organizer,
                'version' => $participant->version + 1,
            ])->save();

            return [$poll, $participant, $isFirst];
        });

        if (! $byOrganizer && ! $participant->is_organizer) {
            $this->notifier->responseReceived($poll, $participant, $isFirst);
        }

        return $participant;
    }

    /**
     * Une, ordena y valida las franjas: dentro de la rejilla de su día y, si
     * se solapan, «puede» gana a «quizá».
     *
     * @param  list<array{window: int, from: int, to: int, state: string}>  $ranges
     * @return list<array{availability_window_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable, state: string}>
     */
    private static function normalize(AvailabilityPoll $poll, array $ranges): array
    {
        $windows = $poll->windows()->get()->keyBy('id');
        $step = $poll->slot_minutes * 60;
        $grid = [];

        foreach ($ranges as $index => $range) {
            $window = $windows->get((int) $range['window']);

            if (! $window instanceof AvailabilityWindow) {
                throw ValidationException::withMessages(["ranges.{$index}.window" => 'Ese día ya no está en la consulta.']);
            }

            $slots = intdiv($window->ends_at->getTimestamp() - $window->starts_at->getTimestamp(), $step);
            if ((int) $range['to'] > $slots) {
                throw ValidationException::withMessages(["ranges.{$index}.to" => 'Esa franja se sale del horario del día.']);
            }

            for ($slot = (int) $range['from']; $slot < (int) $range['to']; $slot++) {
                $current = $grid[$window->id][$slot] ?? null;
                $grid[$window->id][$slot] = $current === 'yes' ? 'yes' : $range['state'];
            }
        }

        $rows = [];
        foreach ($grid as $windowId => $slots) {
            ksort($slots);
            $window = $windows->get($windowId);
            $runs = [];

            foreach ($slots as $slot => $state) {
                $last = array_key_last($runs);
                if ($last !== null && $runs[$last]['to'] === $slot && $runs[$last]['state'] === $state) {
                    $runs[$last]['to'] = $slot + 1;
                } else {
                    $runs[] = ['from' => $slot, 'to' => $slot + 1, 'state' => $state];
                }
            }

            if (count($runs) > self::MAX_RANGES_PER_DAY) {
                throw ValidationException::withMessages(['ranges' => 'Demasiadas franjas en un mismo día: únelas un poco.']);
            }

            foreach ($runs as $run) {
                $rows[] = [
                    'availability_window_id' => (int) $windowId,
                    'starts_at' => $window->starts_at->addSeconds($run['from'] * $step),
                    'ends_at' => $window->starts_at->addSeconds($run['to'] * $step),
                    'state' => $run['state'],
                ];
            }
        }

        return $rows;
    }
}
