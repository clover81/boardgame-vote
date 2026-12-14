<?php

namespace App\Services;

use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Support\PollDecision;

/**
 * @phpstan-type UpcomingMeetup array{
 *     id: int, name: string, starts_on: string, accepts_responses: bool, has_responded: bool,
 *     status?: string, invitations_count?: int, responded_count?: int,
 *     activities: list<array{label: string, time: string|null, answer: string|null}>
 * }
 * @phpstan-type ClosedPoll array{
 *     id: int, name: string, created_on: string|null, is_tied: bool,
 *     winner: array{name: string, image_url: string|null, catalog_url: string|null, expansion: string|null}|null
 * }
 * @phpstan-type GroupActivity array{upcoming: array<int, UpcomingMeetup>, polls: array<int, ClosedPoll>}
 */
class GroupActivityService
{
    /** @return GroupActivity */
    public function forPlayer(Player $player): array
    {
        return $this->forGroup((int) $player->created_by, $player);
    }

    /** @return GroupActivity */
    public function forGroup(int $ownerId, ?Player $player = null): array
    {
        abort_if($player !== null && $player->created_by !== $ownerId, 403);

        return [
            'upcoming' => $this->upcomingMeetups($ownerId, $player),
            'polls' => $this->closedPolls($ownerId, $player),
        ];
    }

    /** @return array<int, UpcomingMeetup> */
    private function upcomingMeetups(int $ownerId, ?Player $player): array
    {
        $meetups = Meetup::query()
            ->select([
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
            ])
            ->where('created_by', $ownerId)
            ->where('status', '<>', 'cancelled')
            ->when($player !== null, fn ($query) => $query->whereIn('status', ['open', 'closed'])
            )
            ->where(
                'starts_on',
                '>=',
                now('Europe/Madrid')->toDateString()
            )
            ->when($player !== null, fn ($query) => $query
                ->whereHas('invitations', fn ($query) => $query->where('player_id', $player->id)
                )
                ->with([
                    'invitations' => fn ($query) => $query->where('player_id', $player->id)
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
            )
            ->when($player === null, fn ($query) => $query->withCount([
                'invitations',
                'invitations as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
            ]))
            ->orderBy('starts_on')
            ->orderBy('id')
            ->when($player !== null, fn ($query) => $query->limit(10))
            ->get();

        return $meetups->map(function (Meetup $meetup) use ($player) {
            $invitation = $player === null ? null : $meetup->invitations->first();

            $activities = [[
                'label' => 'Primera partida',
                'time' => $this->shortTime($meetup->first_game_time),
                'answer' => $invitation?->first_game,
            ]];

            if ($meetup->has_second_game) {
                $activities[] = [
                    'label' => 'Segunda partida',
                    'time' => $this->shortTime($meetup->second_game_time),
                    'answer' => $invitation?->second_game,
                ];
            }

            if ($meetup->has_dinner) {
                $activities[] = [
                    'label' => 'Cena',
                    'time' => $this->shortTime($meetup->dinner_time),
                    'answer' => $invitation?->dinner,
                ];
            }

            return [
                'id' => $meetup->id,
                'name' => $meetup->name,
                'starts_on' => $meetup->starts_on->format('Y-m-d'),
                'accepts_responses' => $meetup->acceptsResponses(),
                'has_responded' => $invitation?->hasResponded() ?? false,
                ...($player === null ? [
                    'status' => $meetup->status,
                    'invitations_count' => (int) $meetup->invitations_count,
                    'responded_count' => (int) $meetup->getAttribute('responded_count'),
                ] : []),
                'activities' => $activities,
            ];
        })->all();
    }

    private function shortTime(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }

    /** @return array<int, ClosedPoll> */
    private function closedPolls(int $ownerId, ?Player $player): array
    {
        $polls = Poll::query()
            ->where('created_by', $ownerId)
            ->where('status', 'closed')
            ->whereNull('tie_break_for_poll_id')
            ->when($player !== null, fn ($query) => $query
                ->whereHas('participants', fn ($query) => $query->where('player_id', $player->id)
                )
            )
            ->with([
                'candidates:id,poll_id,game_id,expansion_id',
                'candidates.game:id,name,image_url',
                'candidates.expansion:id,name',
                'tieBreakPoll' => fn ($query) => $query->where('created_by', $ownerId),
                'tieBreakPoll.candidates:id,poll_id,game_id',
                'tieBreakPoll.candidates.game:id,name',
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
                'scoring_version',
            ]);

        $counts = PollDecision::voteCountsWithTieBreaks($polls);

        $links = app(GroupCatalogLinks::class)->forGames(
            $ownerId,
            $polls->flatMap(fn (Poll $poll) => $poll->candidates->pluck('game_id'))->all()
        );

        return $polls->map(function (Poll $poll) use ($counts, $links) {
            $decision = PollDecision::resolve(
                $poll,
                $counts,
                tieBreakVoteCounts: $counts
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
                    'catalog_url' => $links[$winner->game_id] ?? null,
                    'expansion' => $winner->expansion?->name,
                ] : null,
            ];
        })->all();
    }
}
