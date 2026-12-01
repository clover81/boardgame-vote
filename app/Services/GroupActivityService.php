<?php

namespace App\Services;

use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Support\PollDecision;

class GroupActivityService
{
    public function forPlayer(Player $player): array
    {
        return [
            'upcoming' => $this->upcomingMeetups($player),
            'polls' => $this->closedPolls($player),
        ];
    }

    private function upcomingMeetups(Player $player): array
    {
        $meetups = Meetup::query()
            ->where('created_by', $player->created_by)
            ->whereIn('status', ['open', 'closed'])
            ->where(
                'starts_on',
                '>=',
                now('Europe/Madrid')->toDateString()
            )
            ->whereHas('invitations', fn ($query) =>
                $query->where('player_id', $player->id)
            )
            ->with([
                'invitations' => fn ($query) =>
                    $query->where('player_id', $player->id)
                        ->select([
                            'id',
                            'meetup_id',
                            'player_id',
                            'first_game',
                            'second_game',
                            'dinner',
                            'responded_at',
                        ]),
            ])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->limit(10)
            ->get([
                'id',
                'name',
                'starts_on',
                'timezone',
                'status',
                'response_deadline_at',
                'first_game_time',
                'has_second_game',
                'second_game_time',
                'has_dinner',
                'dinner_time',
            ]);

        return $meetups->map(function (Meetup $meetup) {
            $invitation = $meetup->invitations->first();

            $activities = [[
                'label' => 'Primera partida',
                'time' => $this->shortTime($meetup->first_game_time),
                'answer' => $invitation->first_game,
            ]];

            if ($meetup->has_second_game) {
                $activities[] = [
                    'label' => 'Segunda partida',
                    'time' => $this->shortTime($meetup->second_game_time),
                    'answer' => $invitation->second_game,
                ];
            }

            if ($meetup->has_dinner) {
                $activities[] = [
                    'label' => 'Cena',
                    'time' => $this->shortTime($meetup->dinner_time),
                    'answer' => $invitation->dinner,
                ];
            }

            return [
                'id' => $meetup->id,
                'name' => $meetup->name,
                'starts_on' => $meetup->starts_on->format('Y-m-d'),
                'accepts_responses' => $meetup->acceptsResponses(),
                'has_responded' => $invitation->hasResponded(),
                'activities' => $activities,
            ];
        })->all();
    }

    private function shortTime(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }

    private function closedPolls(Player $player): array
    {
        $polls = Poll::query()
            ->where('created_by', $player->created_by)
            ->where('status', 'closed')
            ->whereNull('tie_break_for_poll_id')
            ->whereHas('participants', fn ($query) =>
                $query->where('player_id', $player->id)
            )
            ->with([
                'candidates:id,poll_id,game_id,expansion_id',
                'candidates.game:id,name,image_url',
                'candidates.expansion:id,name',
                'tieBreakPoll' => fn ($query) =>
                    $query->where('created_by', $player->created_by),
                'tieBreakPoll.candidates:id,poll_id,game_id',
                'tieBreakPoll.candidates.game:id,name',
                'tieBreakPoll.candidates.votes:id,poll_candidate_id,position',
            ])
            ->orderByDesc('id')
            ->limit(10)
            ->get([
                'id',
                'name',
                'created_at',
                'status',
                'single_choice',
                'ranking_slots',
                'tie_break_for_poll_id',
                'tie_break_draw_winner_game_id',
            ]);

        $counts = PollDecision::voteCounts(
            $polls->flatMap(fn (Poll $poll) =>
                $poll->candidates->modelKeys()
            )->all()
        );

        return $polls->map(function (Poll $poll) use ($counts) {
            $decision = PollDecision::resolve(
                $poll,
                $counts,
                usePreloadedTieBreak: true
            );

            $winner = $decision['winner_id'] !== null
                ? $poll->candidates->firstWhere(
                    'id',
                    $decision['winner_id']
                )
                : null;

            return [
                'id' => $poll->id,
                'name' => $poll->name,
                'created_on' => $poll->created_at
                    ?->setTimezone('Europe/Madrid')
                    ->format('Y-m-d'),
                'is_tied' => $decision['is_tied'],
                'winner' => $winner && $winner->game ? [
                    'name' => $winner->game->name,
                    'image_url' => $winner->game->image_url,
                    'expansion' => $winner->expansion?->name,
                ] : null,
            ];
        })->all();
    }
}
