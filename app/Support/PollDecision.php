<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Models\PollCandidate;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @phpstan-type VoteCounts array{first_votes: int, second_votes: int, third_votes: int}
 * @phpstan-type CandidateScore array{candidate: PollCandidate, score: array{int, int, int}, points: int, first: int, second: int, third_votes: int}
 * @phpstan-type ClassificationEntry array{
 *     candidate_id: int,
 *     game: array{id: int, name: string, image_url: string|null},
 *     first_votes: int,
 *     second_votes: int,
 *     third_votes: int,
 *     points: int,
 *     rank: int,
 *     is_winner: bool,
 *     is_top_tie: bool
 * }
 */
final class PollDecision
{
    /**
     * @param  array<int, int>  $candidateIds
     * @return Collection<int, VoteCounts>
     */
    public static function voteCounts(array $candidateIds): Collection
    {
        return Vote::query()
            ->whereIntegerInRaw('poll_candidate_id', $candidateIds)
            ->toBase()
            ->select('poll_candidate_id')
            ->selectRaw('SUM(CASE WHEN position = 1 THEN 1 ELSE 0 END) AS first_votes')
            ->selectRaw('SUM(CASE WHEN position = 2 THEN 1 ELSE 0 END) AS second_votes')
            ->selectRaw('SUM(CASE WHEN position = 3 THEN 1 ELSE 0 END) AS third_votes')
            ->groupBy('poll_candidate_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->poll_candidate_id => [
                'first_votes' => (int) $row->first_votes,
                'second_votes' => (int) $row->second_votes,
                'third_votes' => (int) $row->third_votes,
            ]]);
    }

    /**
     * @param  Collection<int, Poll>  $polls
     * @return Collection<int, VoteCounts>
     */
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

    /**
     * @param  Collection<int, VoteCounts>  $voteCounts
     * @return Collection<int, PollCandidate>
     */
    public static function leadingCandidates(Poll $poll, Collection $voteCounts): Collection
    {
        $scores = self::candidateScores($poll, $voteCounts);
        $bestScore = $scores->max('score');
        if (($bestScore[0] ?? 0) <= 0) {
            return collect();
        }

        return $scores->whereStrict('score', $bestScore)
            ->map(fn (array $entry) => $entry['candidate'])
            ->values();
    }

    /**
     * @param  Collection<int, VoteCounts>  $voteCounts
     * @return Collection<int, ClassificationEntry>
     */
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
            ['points' => $points, 'first' => $first, 'second' => $second] = $entry;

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
                'is_top_tie' => ! $hasWinner && $rank === 1,
            ];
        }

        return collect($results);
    }

    /**
     * @param  Collection<int, VoteCounts>  $voteCounts
     * @return Collection<int, CandidateScore>
     */
    private static function candidateScores(Poll $poll, Collection $voteCounts): Collection
    {
        $secondsFirst = self::breaksTiesBySecondChoices($poll);

        return $poll->candidates->map(function ($candidate) use ($poll, $voteCounts, $secondsFirst) {
            $counts = $voteCounts->get($candidate->id);
            $first = $counts['first_votes'] ?? 0;
            $second = $counts['second_votes'] ?? 0;
            $third = $counts['third_votes'] ?? 0;
            $points = $poll->votePoints($first, $second, $third);

            return [
                'candidate' => $candidate,
                'score' => $secondsFirst ? [$points, $second, $first] : [$points, $first, $second],
                'points' => $points,
                'first' => $first,
                'second' => $second,
                'third_votes' => $third,
            ];
        });
    }

    /**
     * Empate a puntos según la regla de cada votación (scoring_version):
     *  1: gana el de más 1.ª opciones y luego el de más 2.ª (votaciones
     *     cerradas antes del cambio, para no alterar lo ya anunciado);
     *  2: gana el de más 2.ª opciones (el que gusta a más gente) y luego
     *     el de más 1.ª.
     */
    public static function breaksTiesBySecondChoices(Poll $poll): bool
    {
        // Sin la columna cargada no se adivina la regla: un select parcial
        // que la olvide debe fallar, no cambiar un ganador en silencio.
        if (! array_key_exists('scoring_version', $poll->getAttributes())) {
            throw new \LogicException('Falta scoring_version al calcular la votación '.$poll->id.'.');
        }

        return (int) $poll->scoring_version !== 1;
    }

    /**
     * @param  Collection<int, VoteCounts>  $voteCounts
     * @param  Collection<int, VoteCounts>|null  $tieBreakVoteCounts
     * @return array{winner_id: int|null, is_tied: bool}
     */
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

    /**
     * Juego ganador de una votación cerrada o, si hay empate sin resolver,
     * los juegos empatados (para decírselo al organizador sin entrar).
     *
     * @return array{winner: string|null, tied_games: list<string>}
     */
    public static function outcome(Poll $poll): array
    {
        $none = ['winner' => null, 'tied_games' => []];

        if ($poll->status !== 'closed' || $poll->tie_break_for_poll_id !== null) {
            return $none;
        }

        $poll->loadMissing(['candidates.game', 'tieBreakPoll.candidates']);
        $counts = self::voteCountsWithTieBreaks(new EloquentCollection([$poll]));
        $result = self::resolve($poll, $counts, tieBreakVoteCounts: $counts);

        if ($result['winner_id'] !== null) {
            return [
                'winner' => $poll->candidates->firstWhere('id', $result['winner_id'])?->game?->name,
                'tied_games' => [],
            ];
        }

        if (! $result['is_tied']) {
            return $none;
        }

        // Tras un segundo empate solo siguen en el sorteo los líderes de la ronda.
        // Si la ronda sigue abierta o terminó sin votos, permanece el empate original.
        $round = $poll->tieBreakPoll;
        $names = self::leadingCandidates($poll, $counts)
            ->map(fn (PollCandidate $candidate) => (string) $candidate->game?->name);
        if ($round?->status === 'closed') {
            $finalists = PollTieBreakOutcome::firstChoiceLeaders($round, $counts);
            if ($finalists->isNotEmpty()) {
                $names = $finalists->map(fn (array $leader) => $leader['game_name']);
            }
        }

        return [
            'winner' => null,
            'tied_games' => array_values($names->sort(SORT_NATURAL | SORT_FLAG_CASE)->all()),
        ];
    }

    /**
     * Partidas registradas desde esta votación (o su desempate), en orden:
     * juego y ganadores de cada una, para contárselo al organizador sin ir
     * al historial. Desde una votación se pueden registrar varios juegos.
     *
     * @return list<array{game: string, winners: list<string>, team_result: 'won'|'lost'|null}>
     */
    public static function playSummaries(Poll $poll): array
    {
        return self::summarize(Play::query()
            ->where('created_by', $poll->created_by)
            ->whereIn('poll_id', array_filter([$poll->id, $poll->tieBreakPoll?->id])));
    }

    /**
     * Partidas registradas para una quedada sin votación, con el mismo
     * criterio que su recorrido.
     *
     * @return list<array{game: string, winners: list<string>, team_result: 'won'|'lost'|null}>
     */
    public static function manualPlaySummaries(Meetup $meetup): array
    {
        return self::summarize(Play::query()
            ->where('created_by', $meetup->created_by)
            ->whereNull('poll_id')
            ->where('meetup_id', $meetup->id));
    }

    /**
     * @param  Builder<Play>  $query
     * @return list<array{game: string, winners: list<string>, team_result: 'won'|'lost'|null}>
     */
    private static function summarize(Builder $query): array
    {
        return array_values($query
            ->with(['game:id,name', 'players:id,name,created_by'])
            ->orderBy('id')
            ->get()
            ->map(
                /** @return array{game: string, winners: list<string>, team_result: 'won'|'lost'|null} */
                function (Play $play): array {
                    $teamResult = match ($play->team_result) {
                        'won' => 'won',
                        'lost' => 'lost',
                        default => null,
                    };

                    return [
                        'game' => $play->game->name,
                        // En una cooperativa cuenta el resultado del equipo: una marca
                        // individual antigua no la convierte en victoria de nadie.
                        'winners' => $teamResult !== null ? [] : array_values($play->players
                            ->filter(fn ($player) => $player->created_by !== null
                                && $player->created_by === (int) $play->created_by
                                && (bool) $player->pivot->is_winner)
                            ->map(fn ($player) => (string) $player->name)
                            ->all()),
                        'team_result' => $teamResult,
                    ];
                })
            ->all());
    }

    /**
     * hasUnresolvedTie() para varias votaciones con un solo recuento de votos.
     *
     * @param  EloquentCollection<int, Poll>  $polls
     * @return array<int, bool> Por id de votación.
     */
    public static function unresolvedTies(EloquentCollection $polls): array
    {
        $closed = $polls->filter(fn (Poll $poll) => $poll->status === 'closed' && $poll->tie_break_for_poll_id === null);
        $closed->loadMissing(['candidates', 'tieBreakPoll.candidates']);
        $counts = $closed->isEmpty() ? collect() : self::voteCountsWithTieBreaks($closed);

        return $polls->mapWithKeys(fn (Poll $poll) => [
            $poll->id => $closed->contains($poll)
                && self::resolve($poll, $counts, tieBreakVoteCounts: $counts)['is_tied'],
        ])->all();
    }

    /** Votación cerrada con votos pero sin ganador: falta desempate o sorteo. */
    public static function hasUnresolvedTie(Poll $poll): bool
    {
        if ($poll->status !== 'closed' || $poll->tie_break_for_poll_id !== null) {
            return false;
        }

        $poll->loadMissing(['candidates', 'tieBreakPoll.candidates']);
        $counts = self::voteCountsWithTieBreaks(new EloquentCollection([$poll]));

        return self::resolve($poll, $counts, tieBreakVoteCounts: $counts)['is_tied'];
    }
}
