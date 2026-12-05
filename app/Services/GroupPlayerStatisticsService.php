<?php

namespace App\Services;

use App\Models\Player;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type RankingRow array{
 *     id: int, name: string, color: string|null, is_me: bool, total_plays: int, wins: int,
 *     known_results: int, win_rate: int|null, team_wins: int, known_team_results: int
 * }
 * @phpstan-type Companion array{id: int, name: string, color: string|null, plays_together: int}
 * @phpstan-type PlayerSummary array{ranking: array<int, RankingRow>, companions: array<int, Companion>}
 */
class GroupPlayerStatisticsService
{
    /** @return PlayerSummary */
    public function summarize(Player $player): array
    {
        return $this->summarizeForGroup((int) $player->created_by, $player);
    }

    /** @return PlayerSummary */
    public function summarizeForGroup(int $ownerId, ?Player $player = null): array
    {
        abort_if($player !== null && $player->created_by !== $ownerId, 403);

        // Solo las partidas con algun ganador individual
        // registrado tienen un resultado competitivo conocido.
        $knownResults = DB::table('play_player as winner')
            ->join('plays as decided_play', 'decided_play.id', '=', 'winner.play_id')
            ->join('players as winning_player', 'winning_player.id', '=', 'winner.player_id')
            ->where('decided_play.created_by', $ownerId)
            ->where('winning_player.created_by', $ownerId)
            ->whereNull('decided_play.team_result')
            ->where('winner.is_winner', true)
            ->select('winner.play_id')
            ->distinct();

        $participants = DB::table('play_player as pp')
            ->join('plays', 'plays.id', '=', 'pp.play_id')
            ->join('players', 'players.id', '=', 'pp.player_id')
            ->where('plays.created_by', $ownerId)
            ->where('players.created_by', $ownerId);

        $ranking = (clone $participants)
            ->leftJoinSub(
                $knownResults,
                'known_results',
                'known_results.play_id',
                '=',
                'plays.id'
            )
            ->select([
                'players.id',
                'players.name',
                'players.color',
            ])
            ->selectRaw('COUNT(*) AS total_plays')
            ->selectRaw("
                SUM(CASE
                    WHEN plays.team_result IS NULL
                    AND pp.is_winner = 1
                    THEN 1 ELSE 0
                END) AS wins
            ")
            ->selectRaw("
                SUM(CASE
                    WHEN plays.team_result IS NULL
                    AND known_results.play_id IS NOT NULL
                    THEN 1 ELSE 0
                END) AS known_results
            ")
            ->selectRaw("
                SUM(CASE WHEN plays.team_result = 'won'
                    THEN 1 ELSE 0
                END) AS team_wins
            ")
            ->selectRaw("
                SUM(CASE WHEN plays.team_result IN ('won', 'lost')
                    THEN 1 ELSE 0
                END) AS known_team_results
            ")
            ->groupBy(
                'players.id',
                'players.name',
                'players.color'
            )
            ->orderByDesc('total_plays')
            ->orderBy('players.name')
            ->orderBy('players.id')
            ->get()
            ->map(function ($row) use ($player) {
                $known = (int) $row->known_results;
                $wins = (int) $row->wins;

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'color' => $row->color,
                    'is_me' => $player !== null && (int) $row->id === $player->id,
                    'total_plays' => (int) $row->total_plays,
                    'wins' => $wins,
                    'known_results' => $known,
                    'win_rate' => $known > 0
                        ? (int) round($wins / $known * 100)
                        : null,
                    'team_wins' => (int) $row->team_wins,
                    'known_team_results' =>
                        (int) $row->known_team_results,
                ];
            })
            ->all();

        $companions = $player === null ? [] : (clone $participants)
            ->where('players.id', '<>', $player->id)
            ->whereExists(function ($query) use ($player) {
                $query->selectRaw('1')
                    ->from('play_player as mine')
                    ->whereColumn(
                        'mine.play_id',
                        'plays.id'
                    )
                    ->where('mine.player_id', $player->id);
            })
            ->select([
                'players.id',
                'players.name',
                'players.color',
            ])
            ->selectRaw('COUNT(*) AS plays_together')
            ->groupBy(
                'players.id',
                'players.name',
                'players.color'
            )
            ->orderByDesc('plays_together')
            ->orderBy('players.name')
            ->orderBy('players.id')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'color' => $row->color,
                'plays_together' => (int) $row->plays_together,
            ])
            ->all();

        return [
            'ranking' => $ranking,
            'companions' => $companions,
        ];
    }
}
