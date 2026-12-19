<?php

namespace App\Actions\Meetups;

use App\Models\Meetup;
use App\Models\Player;
use App\Support\MeetupForm;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea una quedada con sus invitados. Un reenvío del mismo formulario
 * (misma clave de envío) devuelve la quedada ya creada.
 *
 * @phpstan-import-type MeetupFormData from MeetupForm
 */
final class CreateMeetup
{
    /**
     * @param  MeetupFormData  $validated
     */
    public function handle(int $userId, array $validated, ?CarbonImmutable $deadline): Meetup
    {
        $findExisting = fn () => Meetup::query()
            ->where('created_by', $userId)
            ->where('submission_key', $validated['submission_key'])
            ->first();

        $meetup = $findExisting();

        if ($meetup) {
            return $meetup;
        }

        try {
            return DB::transaction(function () use (
                $validated,
                $userId,
                $deadline
            ) {
                $players = Player::query()
                    ->where('created_by', $userId)
                    ->where('is_active', true)
                    ->whereIn('id', $validated['player_ids'])
                    ->lockForUpdate()
                    ->get();

                if ($players->count() !== count($validated['player_ids'])) {
                    throw ValidationException::withMessages([
                        'player_ids' => 'Revisa los jugadores seleccionados.',
                    ]);
                }

                $meetup = Meetup::create([
                    'created_by' => $userId,
                    'name' => $validated['name'],
                    'starts_on' => $validated['starts_on'],
                    'timezone' => MeetupForm::TIMEZONE,
                    'first_game_time' => $validated['first_game_time'] ?? null,
                    'has_second_game' => $validated['has_second_game'],
                    'second_game_time' => $validated['second_game_time'] ?? null,
                    'has_dinner' => $validated['has_dinner'],
                    'dinner_time' => $validated['dinner_time'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'response_deadline_at' => $deadline,
                    'notify_by_email' => $validated['notify_by_email'],
                    'submission_key' => $validated['submission_key'],
                ]);

                $meetup->invitations()->createMany(
                    $players->map(fn (Player $player) => [
                        'player_id' => $player->id,
                        'display_name' => $player->name,
                        'color' => $player->color,
                    ])->all()
                );

                return $meetup;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $meetup = $findExisting();

            if (! $meetup) {
                throw $exception;
            }

            return $meetup;
        }
    }
}
