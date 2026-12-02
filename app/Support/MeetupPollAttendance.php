<?php

namespace App\Support;

use App\Models\MeetupInvitation;
use App\Models\Poll;
use Illuminate\Support\Collection;

class MeetupPollAttendance
{
    /** @param Collection<int, MeetupInvitation> $availableInvitations */
    public static function differences(Poll $poll, Collection $availableInvitations): array
    {
        $activity = (int) $poll->meetup_slot === 2 ? 'second_game' : 'first_game';

        $confirmed = $availableInvitations->filter(fn (MeetupInvitation $guest) =>
            $guest->hasResponded() && $guest->{$activity} === 'yes'
        );
        $confirmedIds = $confirmed->pluck('player_id')->all();
        $participantIds = $poll->participants->pluck('player_id')->filter()
            ->map(fn ($id) => (int) $id)->all();

        return [
            'confirmed_not_in_poll' => $confirmed
                ->reject(fn (MeetupInvitation $guest) => in_array($guest->player_id, $participantIds, true))
                ->pluck('display_name')->values()->all(),
            'poll_not_confirmed' => $poll->participants
                ->reject(fn ($participant) => $participant->player_id !== null
                    && in_array((int) $participant->player_id, $confirmedIds, true))
                ->pluck('display_name')->values()->all(),
        ];
    }
}
