<?php

namespace App\Support;

use App\Models\Poll;

/**
 * Juegos candidatos que no admiten el número de jugadores de la votación,
 * con el aviso que se muestra al organizador.
 */
final class PollCandidateCapacity
{
    /** @return array{candidate_ids: list<int>, message: ?string} */
    public static function issues(Poll $poll, int $playerCount): array
    {
        $poll->loadMissing('candidates.game:id,name,min_players,max_players');
        $incompatibleCandidates = $poll->candidates->filter(function ($candidate) use ($playerCount) {
            $game = $candidate->game;

            return $game !== null
                && ($playerCount < (int) $game->min_players || $playerCount > (int) $game->max_players);
        });

        if ($incompatibleCandidates->isEmpty()) {
            return ['candidate_ids' => [], 'message' => null];
        }

        $names = $incompatibleCandidates->map(fn ($candidate) => "«{$candidate->game->name}»")->join(', ', ' y ');
        $verb = $incompatibleCandidates->count() === 1 ? 'no admite' : 'no admiten';

        return [
            'candidate_ids' => array_map('intval', array_values($incompatibleCandidates->modelKeys())),
            'message' => "{$names} {$verb} {$playerCount} jugadores.",
        ];
    }
}
