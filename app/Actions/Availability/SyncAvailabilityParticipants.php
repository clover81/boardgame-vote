<?php

namespace App\Actions\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Deja los participantes de la consulta como los eligió el organizador: él
 * mismo (con su jugador, si lo tiene) y los jugadores elegidos. Quien ya
 * estaba conserva su enlace y sus respuestas.
 */
final class SyncAvailabilityParticipants
{
    /**
     * @param  Collection<int, Player>  $players
     * @return list<int> ids de los participantes nuevos
     */
    public static function sync(AvailabilityPoll $poll, User $user, Collection $players, bool $includeSelf): array
    {
        $self = $user->self_player_id === null ? null : Player::query()
            ->whereKey($user->self_player_id)
            ->where('created_by', $user->id)
            ->first();

        $current = $poll->participants()->get();
        $added = [];

        // El organizador: una fila marcada, con su jugador si lo tiene.
        $organizer = $current->firstWhere('is_organizer', true);
        if ($includeSelf && $organizer === null) {
            $existingSelf = $self ? $current->firstWhere('player_id', $self->id) : null;
            if ($existingSelf !== null) {
                $existingSelf->forceFill(['is_organizer' => true])->save();
            } else {
                $created = $poll->participants()->create([
                    'player_id' => $self?->id,
                    'display_name' => $self->name ?? $user->name,
                    'color' => $self?->color,
                    'is_organizer' => true,
                ]);
                $added[] = $created->id;
            }
        } elseif (! $includeSelf && $organizer !== null) {
            $organizer->delete();
        }

        $wanted = $players->keyBy('id');
        foreach ($current as $participant) {
            if ($participant->is_organizer || $participant->player_id === null) {
                continue;
            }

            if (! $wanted->has($participant->player_id)) {
                $participant->delete();
            }
        }

        $present = $poll->participants()->whereNotNull('player_id')->pluck('player_id')->map(fn ($id) => (int) $id)->all();
        foreach ($players as $player) {
            if (in_array($player->id, $present, true)) {
                continue;
            }

            $added[] = AvailabilityParticipant::query()->forceCreate([
                'availability_poll_id' => $poll->id,
                'player_id' => $player->id,
                'display_name' => $player->name,
                'color' => $player->color,
                'is_organizer' => false,
            ])->id;
        }

        return $added;
    }
}
