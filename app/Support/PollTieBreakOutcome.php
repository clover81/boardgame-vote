<?php

namespace App\Support;

use App\Models\Poll;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type VoteCounts from PollDecision
 *
 * @phpstan-type Leader array{game_id: int, game_name: string, votes: int}
 * @phpstan-type Outcome array{
 *     poll_id: int,
 *     status: string,
 *     winner: array{game_id: int, game_name: string, votes: int, method: 'votes'|'draw'}|null,
 *     draw_game_ids: list<int>,
 *     has_counted_votes: bool
 * }
 */
final class PollTieBreakOutcome
{
    /**
     * @param  Collection<int, VoteCounts>|null  $voteCounts
     * @return Collection<int, Leader>
     */
    public static function firstChoiceLeaders(Poll $round, ?Collection $voteCounts = null): Collection
    {
        $round->loadMissing(['candidates:id,poll_id,game_id', 'candidates.game:id,name']);
        $voteCounts ??= PollDecision::voteCounts($round->candidates->modelKeys());

        $scores = $round->candidates
            ->filter(fn ($candidate) => $candidate->game !== null)
            ->map(fn ($candidate) => [
                'game_id' => (int) $candidate->game_id,
                'game_name' => $candidate->game->name,
                'votes' => $voteCounts->get($candidate->id)['first_votes'] ?? 0,
            ]);

        $maximum = $scores->max('votes');

        return $maximum > 0 ? $scores->whereStrict('votes', $maximum)->values() : collect();
    }

    /**
     * @param  Collection<int, VoteCounts>|null  $voteCounts
     * @return Outcome|null
     */
    public static function forOriginal(
        Poll $original,
        ?Collection $voteCounts = null
    ): ?array {
        $round = $voteCounts !== null && $original->relationLoaded('tieBreakPoll')
            ? $original->getRelation('tieBreakPoll')
            : $original->tieBreakPoll()->first();

        if ($round === null) {
            return null;
        }

        $outcome = [
            'poll_id' => (int) $round->id,
            'status' => $round->status,
            'winner' => null,
            'draw_game_ids' => [],
            'has_counted_votes' => false,
        ];

        if ($round->status !== 'closed') {
            return $outcome;
        }

        $leaders = self::firstChoiceLeaders($round, $voteCounts);
        if ($leaders->isEmpty()) {
            return $outcome;
        }

        $outcome['has_counted_votes'] = true;

        if ($leaders->count() === 1) {
            $outcome['winner'] = [...$leaders->first(), 'method' => 'votes'];

            return $outcome;
        }

        $drawWinnerId = $original->tie_break_draw_winner_game_id;

        if ($drawWinnerId !== null) {
            $drawWinner = $leaders->firstWhere('game_id', (int) $drawWinnerId);

            if ($drawWinner !== null) {
                $outcome['winner'] = [...$drawWinner, 'method' => 'draw'];
            }
        }

        if ($outcome['winner'] === null) {
            $outcome['draw_game_ids'] = array_values($leaders->pluck('game_id')->all());
        }

        return $outcome;
    }
}
