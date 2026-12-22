<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Facades\DB;

final class DiscoveryCoverage
{
    /** @return list<array{players: int, ideal: int, allowed: int, plays: int}> */
    public static function forUser(int $userId): array
    {
        $games = Game::query()->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query->where('game_collections.created_by', $userId))
            ->with('idealPlayerCounts')->get(['id', 'min_players', 'max_players']);

        $attendance = DB::table('play_player')
            ->join('plays', 'plays.id', '=', 'play_player.play_id')
            ->where('plays.created_by', $userId)
            ->where('plays.played_at', '>=', now()->subYear()->toDateString())
            ->groupBy('play_player.play_id')
            ->selectRaw('COUNT(DISTINCT play_player.player_id) AS players')
            ->pluck('players')->map(fn ($players) => (int) $players)->countBy();

        $coverage = [];
        foreach (range(2, 10) as $players) {
            $ideal = 0;
            $allowed = 0;
            foreach ($games as $game) {
                $range = $game->catalogPlayerRange();
                if ($range['min_players'] !== null && $range['max_players'] !== null
                    && $range['min_players'] <= $players && $range['max_players'] >= $players) {
                    $allowed++;
                }
                if (in_array($players, $range['ideal_player_counts'], true)) {
                    $ideal++;
                }
            }

            $coverage[] = ['players' => $players, 'ideal' => $ideal, 'allowed' => $allowed, 'plays' => (int) $attendance->get($players, 0)];
        }

        return $coverage;
    }
}
