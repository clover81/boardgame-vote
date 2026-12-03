<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MeetupGameSuggestions
{
    public static function games(Meetup $meetup): Builder
    {
        return Game::query()->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $meetup->created_by)
                ->where('game_collections.is_public', true));
    }

    public static function eligibleSlots(Meetup $meetup, MeetupInvitation $guest): array
    {
        if (!$guest->hasResponded() || $meetup->status === 'cancelled') {
            return [];
        }

        $answers = [1 => $guest->first_game];
        if ($meetup->has_second_game) {
            $answers[2] = $guest->second_game;
        }

        return array_keys(array_filter($answers, fn ($answer) => in_array($answer, ['yes', 'maybe'], true)));
    }

    public static function openSlots(Meetup $meetup, array $eligibleSlots, bool $lockPolls = false): array
    {
        if ($eligibleSlots === [] || !in_array($meetup->status, ['open', 'closed'], true)
            || $meetup->starts_on->toDateString() < now($meetup->timezone)->toDateString()) {
            return [];
        }

        $started = $meetup->polls()->where('created_by', $meetup->created_by)
            ->whereIn('meetup_slot', $eligibleSlots)
            ->when($lockPolls, fn ($query) => $query->lockForUpdate())
            ->get(['meetup_slot', 'status'])
            ->whereIn('status', ['open', 'closed'])
            ->pluck('meetup_slot')->all();

        return array_values(array_diff($eligibleSlots, $started));
    }

    public static function forOrganizer(Meetup $meetup, int $slot): array
    {
        $answerColumn = $slot === 2 ? 'guest.second_game' : 'guest.first_game';

        return DB::table('meetup_game_suggestions as suggestion')
            ->join('meetup_invitations as guest', 'guest.id', '=', 'suggestion.meetup_invitation_id')
            ->where('guest.meetup_id', $meetup->id)
            ->where('suggestion.meetup_slot', $slot)
            ->whereNotNull('guest.responded_at')
            ->whereIn($answerColumn, ['yes', 'maybe'])
            ->orderBy('guest.display_name')
            ->get(['suggestion.game_id', 'guest.display_name'])
            ->groupBy('game_id')
            ->map(fn ($guests) => $guests->pluck('display_name')->unique()->values()->all())
            ->all();
    }
}
