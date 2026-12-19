<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Poll;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formulario de quedada: validación (con el plazo en hora española),
 * valores iniciales al editar o duplicar y qué se puede cambiar.
 *
 * @phpstan-type MeetupFormData array{
 *     name: string, starts_on: string, first_game_time?: string|null,
 *     has_second_game: bool|0|1|'0'|'1', second_game_time?: string|null,
 *     has_dinner: bool|0|1|'0'|'1', dinner_time?: string|null, description?: string|null,
 *     response_deadline_at?: string|null, notify_by_email: bool|0|1|'0'|'1',
 *     submission_key: string, player_ids: array<array-key, int|numeric-string>
 * }
 */
final class MeetupForm
{
    public const TIMEZONE = 'Europe/Madrid';

    /**
     * @return array{MeetupFormData, CarbonImmutable|null}
     */
    public static function validated(
        Request $request,
        ?Meetup $meetup = null
    ): array {
        $userId = $request->user()->id;

        $existingIds = $meetup
            ? $meetup->invitations()
                ->whereNotNull('player_id')
                ->pluck('player_id')
                ->all()
            : [];

        $previousDeadline = $meetup?->response_deadline_at
            ?->setTimezone(self::TIMEZONE)
            ->format('Y-m-d\TH:i');

        /** @var MeetupFormData $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starts_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.now(self::TIMEZONE)->toDateString(),
            ],
            'first_game_time' => ['nullable', 'date_format:H:i'],
            'has_second_game' => ['required', 'boolean'],
            'second_game_time' => [
                Rule::excludeIf(! $request->boolean('has_second_game')),
                'nullable',
                'date_format:H:i',
            ],
            'has_dinner' => ['required', 'boolean'],
            'dinner_time' => [
                Rule::excludeIf(! $request->boolean('has_dinner')),
                'nullable',
                'date_format:H:i',
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'response_deadline_at' => [
                'nullable',
                'date_format:Y-m-d\TH:i',
            ],
            'notify_by_email' => ['required', 'boolean'],
            'submission_key' => ['required', 'uuid'],
            'player_ids' => ['required', 'array', 'min:1', 'max:100'],
            'player_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('players', 'id')->where(
                    fn ($query) => $query
                        ->where('created_by', $userId)
                        ->where(fn ($players) => $players
                            ->where('is_active', true)
                            ->orWhereIn('id', $existingIds)
                        )
                ),
            ],
        ]);

        // El formulario trabaja en hora española y la BD en UTC.
        $deadline = null;

        if (! empty($validated['response_deadline_at'])) {
            $deadline = CarbonImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $validated['response_deadline_at'],
                self::TIMEZONE
            );

            if (
                $deadline->format('Y-m-d\TH:i')
                    !== $validated['response_deadline_at']
                || (
                    $deadline->lessThanOrEqualTo(now())
                    && $validated['response_deadline_at'] !== $previousDeadline
                )
                || $deadline->toDateString() > $validated['starts_on']
            ) {
                throw ValidationException::withMessages([
                    'response_deadline_at' => 'El plazo debe ser futuro y no posterior al día de la quedada.',
                ]);
            }

            $deadline = $deadline->utc();
        }

        return [$validated, $deadline];
    }

    /**
     * @param  array<int, int>  $playerIds
     * @return array{
     *     name: string, starts_on: string, first_game_time: string, has_second_game: bool, second_game_time: string,
     *     has_dinner: bool, dinner_time: string, description: string, response_deadline_at: string,
     *     notify_by_email: bool, player_ids: array<int, int>
     * }
     */
    public static function defaults(
        Meetup $meetup,
        array $playerIds,
        bool $duplicate = false
    ): array {
        return [
            'name' => $meetup->name,
            'starts_on' => $duplicate
                ? now(self::TIMEZONE)->toDateString()
                : $meetup->starts_on->toDateString(),
            'first_game_time' => substr($meetup->first_game_time ?? '', 0, 5),
            'has_second_game' => $meetup->has_second_game,
            'second_game_time' => substr($meetup->second_game_time ?? '', 0, 5),
            'has_dinner' => $meetup->has_dinner,
            'dinner_time' => substr($meetup->dinner_time ?? '', 0, 5),
            'description' => $meetup->description ?? '',
            'response_deadline_at' => $duplicate
                ? ''
                : ($meetup->response_deadline_at
                    ?->setTimezone(self::TIMEZONE)
                    ->format('Y-m-d\TH:i') ?? ''),
            'notify_by_email' => $meetup->notify_by_email,
            'player_ids' => $playerIds,
        ];
    }

    public static function canEdit(Meetup $meetup): bool
    {
        return $meetup->status !== 'cancelled'
            && $meetup->starts_on->toDateString()
                >= now(self::TIMEZONE)->toDateString();
    }

    public static function activitiesLocked(Meetup $meetup): bool
    {
        return $meetup->status !== 'draft'
            || $meetup->invitations()
                ->whereNotNull('responded_at')
                ->exists()
            || Poll::query()
                ->where('meetup_id', $meetup->id)
                ->exists();
    }
}
