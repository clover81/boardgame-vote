<?php

namespace App\Support;

use App\Models\MeetupInvitation;
use App\Models\Poll;
use Illuminate\Support\Collection;

class MeetupPollAttendance
{
    /**
     * @param  Collection<int, MeetupInvitation>  $availableInvitations
     * @return array{
     *     confirmed_not_in_poll: list<string>,
     *     missing_invitations: Collection<int, MeetupInvitation>,
     *     poll_not_confirmed: list<string>,
     * }
     */
    public static function differences(Poll $poll, Collection $availableInvitations): array
    {
        $confirmed = $availableInvitations->filter(fn (MeetupInvitation $guest) => self::isConfirmed($poll, $guest)
        );
        $confirmedIds = $confirmed->pluck('player_id')->all();
        $participantIds = $poll->participants->pluck('player_id')->filter()
            ->map(fn ($id) => (int) $id)->all();

        $missing = $confirmed->reject(fn (MeetupInvitation $guest) => in_array($guest->player_id, $participantIds, true)
        );

        return [
            'confirmed_not_in_poll' => array_values($missing->map(fn (MeetupInvitation $guest) => $guest->display_name)->all()),
            'missing_invitations' => $missing,
            'poll_not_confirmed' => array_values($poll->participants
                ->reject(fn ($participant) => $participant->player_id !== null
                    && in_array((int) $participant->player_id, $confirmedIds, true))
                ->map(fn ($participant) => $participant->display_name)->all()),
        ];
    }

    public static function isConfirmed(Poll $poll, MeetupInvitation $guest): bool
    {
        $activity = (int) $poll->meetup_slot === 2 ? 'second_game' : 'first_game';

        return $guest->hasResponded() && $guest->{$activity} === 'yes';
    }
}
