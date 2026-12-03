<?php

namespace App\Support;

use App\Models\Poll;
use App\Models\Vote;
use Illuminate\Support\Collection;

final class PollDecision
{
    public static function voteCounts(array $candidateIds): Collection
    {
        return Vote::query()
            ->whereIntegerInRaw('poll_candidate_id', $candidateIds)
            ->select('poll_candidate_id')
            ->selectRaw('SUM(CASE WHEN position = 1 THEN 1 ELSE 0 END) AS first_votes')
            ->selectRaw('SUM(CASE WHEN position = 2 THEN 1 ELSE 0 END) AS second_votes')
            ->selectRaw('SUM(CASE WHEN position = 3 THEN 1 ELSE 0 END) AS third_votes')
            ->groupBy('poll_candidate_id')
            ->get()
            ->keyBy('poll_candidate_id');
    }

    /** @param Collection<int, Poll> $polls */
    public static function voteCountsWithTieBreaks(Collection $polls): Collection
    {
        return self::voteCounts($polls->flatMap(function (Poll $poll) {
            $round = $poll->tieBreakPoll;

            return [
                ...$poll->candidates->modelKeys(),
                ...($round?->status === 'closed' ? $round->candidates->modelKeys() : []),
            ];
        })->all());
    }

    public static function leadingCandidates(Poll $poll, Collection $voteCounts): Collection
    {
        $scores = $poll->candidates->map(function ($candidate) use ($poll, $voteCounts) {
            $counts = $voteCounts->get($candidate->id);
            $first = (int) ($counts?->first_votes ?? 0);
            $second = (int) ($counts?->second_votes ?? 0);
            $third = (int) ($counts?->third_votes ?? 0);

            return [
                'candidate' => $candidate,
                'score' => [$poll->votePoints($first, $second, $third), $first, $second],
            ];
        });

        $bestScore = $scores->max('score');
        if (($bestScore[0] ?? 0) <= 0) {
            return collect();
        }

        return $scores->whereStrict('score', $bestScore)->pluck('candidate')->values();
    }

    /** @return array{winner_id: int|null, is_tied: bool} */
    public static function resolve(
        Poll $poll,
        Collection $voteCounts,
        ?Collection $tieBreakVoteCounts = null
    ): array {
        $leaders = self::leadingCandidates($poll, $voteCounts);
        $hasVotes = $leaders->isNotEmpty();
        $winnerId = $leaders->count() === 1 ? (int) $leaders->first()->id : null;

        if ($hasVotes && $winnerId === null && $poll->tie_break_for_poll_id === null) {
            $gameId = PollTieBreakOutcome::forOriginal($poll, $tieBreakVoteCounts)['winner']['game_id'] ?? null;
            if ($gameId !== null) {
                $winnerId = $poll->candidates->firstWhere('game_id', $gameId)?->id;
            }
        }

        return ['winner_id' => $winnerId, 'is_tied' => $winnerId === null && $hasVotes];
    }
}
