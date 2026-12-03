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
        $scores = self::candidateScores($poll, $voteCounts);
        $bestScore = $scores->max('score');
        if (($bestScore[0] ?? 0) <= 0) {
            return collect();
        }

        return $scores->whereStrict('score', $bestScore)->pluck('candidate')->values();
    }

    public static function classification(Poll $poll, Collection $voteCounts): Collection
    {
        if ($voteCounts->isEmpty()) {
            return collect();
        }

        $scores = self::candidateScores($poll, $voteCounts)
            // El nombre ordena los empates visualmente, sin cambiar el puesto.
            ->sort(fn (array $a, array $b) => ($b['score'] <=> $a['score'])
                ?: strcasecmp($a['candidate']->game->name, $b['candidate']->game->name))
            ->values();

        $leadingScore = $scores->first()['score'] ?? null;
        if (($leadingScore[0] ?? 0) <= 0) {
            return collect();
        }

        $hasWinner = $leadingScore !== ($scores->get(1)['score'] ?? null);
        $previousScore = null;
        $rank = 0;
        $results = [];

        foreach ($scores as $index => $entry) {
            $candidate = $entry['candidate'];
            [$points, $first, $second] = $entry['score'];

            if ($entry['score'] !== $previousScore) {
                $rank = $index + 1;
                $previousScore = $entry['score'];
            }

            $results[] = [
                'candidate_id' => $candidate->id,
                'game' => [
                    'id' => $candidate->game->id,
                    'name' => $candidate->game->name,
                    'image_url' => $candidate->game->image_url,
                ],
                'first_votes' => $first,
                'second_votes' => $second,
                'third_votes' => $entry['third_votes'],
                'points' => $points,
                'rank' => $rank,
                'is_winner' => $hasWinner && $rank === 1,
                'is_top_tie' => !$hasWinner && $rank === 1,
            ];
        }

        return collect($results);
    }

    private static function candidateScores(Poll $poll, Collection $voteCounts): Collection
    {
        return $poll->candidates->map(function ($candidate) use ($poll, $voteCounts) {
            $counts = $voteCounts->get($candidate->id);
            $first = (int) ($counts?->first_votes ?? 0);
            $second = (int) ($counts?->second_votes ?? 0);
            $third = (int) ($counts?->third_votes ?? 0);

            return [
                'candidate' => $candidate,
                'score' => [$poll->votePoints($first, $second, $third), $first, $second],
                'third_votes' => $third,
            ];
        });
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
