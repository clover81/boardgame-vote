<?php

namespace App\Actions\Meetups;

use App\Models\Meetup;
use App\Models\Player;
use App\Services\MeetupGuestNotifier;
use App\Support\MeetupForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda los cambios de una quedada editable: datos, horario e invitados.
 * Las actividades no cambian si ya hay respuestas o votaciones, un cambio
 * de horario con respuestas exige confirmar que se avisará a los invitados
 * y no se retiran invitados que ya han respondido.
 */
final class UpdateMeetup
{
    public function handle(Request $request, Meetup $meetup): void
    {
        DB::transaction(function () use ($request, $meetup) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(MeetupForm::canEdit($locked), 403);

            [$validated, $deadline] = MeetupForm::validated(
                $request,
                $locked
            );

            if (
                MeetupForm::activitiesLocked($locked)
                && (
                    $locked->has_second_game !== (bool) $validated['has_second_game']
                    || $locked->has_dinner !== (bool) $validated['has_dinner']
                )
            ) {
                throw ValidationException::withMessages([
                    'has_second_game' => 'No se pueden cambiar las actividades de una quedada con confirmaciones abiertas o respuestas registradas.',
                ]);
            }

            $scheduleChanged = $locked->starts_on->toDateString() !== $validated['starts_on'];

            foreach (['first_game_time', 'second_game_time', 'dinner_time'] as $field) {
                $before = substr($locked->{$field} ?? '', 0, 5);
                $after = $validated[$field] ?? '';
                $scheduleChanged = $scheduleChanged || $before !== $after;
            }

            if (
                $scheduleChanged
                && $locked->invitations()->whereNotNull('responded_at')->exists()
            ) {
                $request->validate([
                    'confirm_schedule_change' => ['accepted'],
                ], [
                    'confirm_schedule_change.accepted' => 'Confirma que avisarás a tus invitados del cambio de fecha u horario.',
                ]);
            }

            $selectedIds = array_map('intval', $validated['player_ids']);

            $existing = $locked->invitations()
                ->lockForUpdate()
                ->get();

            $existingIds = $existing
                ->whereNotNull('player_id')
                ->pluck('player_id')
                ->all();

            $removed = $existing->filter(fn ($guest) => $guest->player_id !== null
                && ! in_array($guest->player_id, $selectedIds, true)
            );

            if ($removed->contains(fn ($guest) => $guest->hasResponded())) {
                throw ValidationException::withMessages([
                    'player_ids' => 'No puedes retirar invitados que ya han respondido.',
                ]);
            }

            $players = Player::query()
                ->where('created_by', $request->user()->id)
                ->whereIn('id', $selectedIds)
                ->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->orWhereIn('id', $existingIds)
                )
                ->lockForUpdate()
                ->get();

            if ($players->count() !== count($selectedIds)) {
                throw ValidationException::withMessages([
                    'player_ids' => 'Revisa los jugadores seleccionados.',
                ]);
            }

            $locked->update([
                'name' => $validated['name'],
                'starts_on' => $validated['starts_on'],
                'first_game_time' => $validated['first_game_time'] ?? null,
                'has_second_game' => $validated['has_second_game'],
                'second_game_time' => $validated['second_game_time'] ?? null,
                'has_dinner' => $validated['has_dinner'],
                'dinner_time' => $validated['dinner_time'] ?? null,
                'description' => $validated['description'] ?? null,
                'response_deadline_at' => $deadline,
                'notify_by_email' => $validated['notify_by_email'],
            ]);

            foreach ($removed as $guest) {
                $guest->delete();
            }

            $added = [];
            foreach ($players as $player) {
                if (! in_array($player->id, $existingIds, true)) {
                    $added[] = (int) $locked->invitations()->create([
                        'player_id' => $player->id,
                        'display_name' => $player->name,
                        'color' => $player->color,
                    ])->id;
                }
            }

            // Con la quedada ya abierta, los nuevos reciben la invitación
            // (al confirmarse la transacción); los demás no la repiten.
            rescue(fn () => app(MeetupGuestNotifier::class)->guestsAdded($locked, $added));

            // No se modifican las respuestas ni los enlaces
            // personales de los invitados que se conservan.
        }, 3);
    }
}
