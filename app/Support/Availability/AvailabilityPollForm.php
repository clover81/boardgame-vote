<?php

namespace App\Support\Availability;

use App\Models\AvailabilityPoll;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formulario de la consulta: días con su horario, duración mínima, plazo e
 * invitados. Las horas son de Madrid; aquí se convierten en instantes.
 *
 * @phpstan-type WindowData array{date: string, start: string, end: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}
 * @phpstan-type PollData array{
 *     name: string, description: string|null, min_duration_minutes: int|null,
 *     responses_close_at: CarbonImmutable|null, windows: list<WindowData>,
 *     player_ids: list<int>, include_self: bool, submission_key: string|null
 * }
 */
final class AvailabilityPollForm
{
    public const TIMEZONE = 'Europe/Madrid';

    public const MAX_DAYS = 31;

    public const MAX_MONTHS_AHEAD = 6;

    /** @return PollData */
    public static function validated(Request $request, ?AvailabilityPoll $poll = null): array
    {
        $today = now(self::TIMEZONE)->toDateString();
        $limit = now(self::TIMEZONE)->addMonthsNoOverflow(self::MAX_MONTHS_AHEAD)->toDateString();
        // Al editar se pueden conservar los días ya propuestos aunque hayan pasado.
        $existing = $poll?->windows()->get()->map(fn ($window) => $window->local_date->toDateString())->all() ?? [];
        $time = ['required', 'string', 'regex:/\A([01]\d|2[0-3]):[03]0\z/'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'days' => ['required', 'array', 'min:1', 'max:'.self::MAX_DAYS],
            'days.*' => ['required', 'array:date,start,end'],
            'days.*.date' => [
                'required', 'date_format:Y-m-d', 'distinct',
                function (string $attribute, mixed $value, \Closure $fail) use ($today, $limit, $existing) {
                    if (is_string($value) && ! in_array($value, $existing, true) && ($value < $today || $value > $limit)) {
                        $fail('Elige días a partir de hoy y en los próximos '.self::MAX_MONTHS_AHEAD.' meses.');
                    }
                },
            ],
            'days.*.start' => $time,
            'days.*.end' => $time,
            'min_duration_minutes' => ['nullable', 'integer', 'min:30', 'max:1440', 'multiple_of:30'],
            'responses_close_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'player_ids' => ['required', 'array', 'min:1', 'max:100'],
            'player_ids.*' => [
                'required', 'integer', 'distinct',
                Rule::exists('players', 'id')->where('created_by', $request->user()->id),
            ],
            'include_self' => ['required', 'boolean'],
            'submission_key' => [$poll ? 'nullable' : 'required', 'uuid'],
        ], [
            'days.required' => 'Elige al menos un día.',
            'days.max' => 'Como mucho, '.self::MAX_DAYS.' días.',
            'days.*.start.regex' => 'Usa horas en punto o y media.',
            'days.*.end.regex' => 'Usa horas en punto o y media.',
            'player_ids.required' => 'Elige al menos a una persona.',
            'min_duration_minutes.multiple_of' => 'Usa múltiplos de media hora.',
        ]);

        $windows = [];
        foreach (array_values($validated['days']) as $index => $day) {
            try {
                [$startsAt, $endsAt] = AvailabilityTime::window($day['date'], $day['start'], $day['end'], self::TIMEZONE);
            } catch (NonexistentLocalTime $exception) {
                $field = $exception->date === $day['date'] && $exception->time === $day['start'] ? 'start' : 'end';

                throw ValidationException::withMessages([
                    "days.{$index}.{$field}" => "Las {$exception->time} no existen ese día por el cambio de hora.",
                ]);
            }

            $windows[] = ['date' => $day['date'], 'start' => $day['start'], 'end' => $day['end'], 'starts_at' => $startsAt, 'ends_at' => $endsAt];
        }

        usort($windows, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        $minimum = isset($validated['min_duration_minutes']) ? (int) $validated['min_duration_minutes'] : null;
        $longest = 0;
        foreach ($windows as $window) {
            $longest = max($longest, (int) $window['starts_at']->diffInMinutes($window['ends_at']));
        }
        if ($minimum !== null && $minimum > $longest) {
            throw ValidationException::withMessages([
                'min_duration_minutes' => 'Es más larga que el horario de todos los días.',
            ]);
        }

        $closeAt = null;
        if (! empty($validated['responses_close_at'])) {
            $closeAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $validated['responses_close_at'], self::TIMEZONE);
            $unchanged = $poll?->responses_close_at?->equalTo($closeAt) ?? false;

            if ($closeAt === null || (! $unchanged && ! $closeAt->isFuture())) {
                throw ValidationException::withMessages(['responses_close_at' => 'El plazo tiene que ser posterior a ahora.']);
            }

            $closeAt = $closeAt->utc();
        }

        return [
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) && trim($validated['description']) !== '' ? trim($validated['description']) : null,
            'min_duration_minutes' => $minimum,
            'responses_close_at' => $closeAt,
            'windows' => $windows,
            'player_ids' => array_values(array_map('intval', $validated['player_ids'])),
            'include_self' => (bool) $validated['include_self'],
            'submission_key' => $validated['submission_key'] ?? null,
        ];
    }
}
