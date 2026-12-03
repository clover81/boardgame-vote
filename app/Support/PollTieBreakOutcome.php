<?php

namespace App\Support;

use App\Models\Poll;
use Illuminate\Support\Collection;

final class PollTieBreakOutcome
{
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
            'has_counted_votes' => false,
        ];

        if ($round->status !== 'closed') {
            return $outcome;
        }

        $round->loadMissing('candidates.game:id,name');
        $voteCounts ??= PollDecision::voteCounts($round->candidates->modelKeys());

        $scores = $round->candidates
            ->filter(fn ($candidate) => $candidate->game !== null)
            ->map(fn ($candidate) => [
                'game_id' => (int) $candidate->game_id,
                'game_name' => $candidate->game->name,
                'votes' => (int) ($voteCounts->get($candidate->id)?->first_votes ?? 0),
            ])
            ->sortByDesc('votes')
            ->values();

        $leader = $scores->first();
        $second = $scores->get(1);

        if ($leader === null || $leader['votes'] <= 0) {
            return $outcome;
        }

        $outcome['has_counted_votes'] = true;

        if ($second === null || $leader['votes'] > $second['votes']) {
            $outcome['winner'] = [...$leader, 'method' => 'votes'];

            return $outcome;
        }

        $drawWinnerId = $original->tie_break_draw_winner_game_id;

        if ($drawWinnerId !== null) {
            $drawWinner = $scores->first(
                fn (array $score) =>
                    $score['votes'] === $leader['votes']
                    && $score['game_id'] === (int) $drawWinnerId
            );

            if ($drawWinner !== null) {
                $outcome['winner'] = [...$drawWinner, 'method' => 'draw'];
            }
        }

        return $outcome;
    }
}
