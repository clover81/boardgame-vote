<?php

namespace App\Services;

use App\Models\Play;
use App\Models\Player;
use App\Models\User;

class GroupStatisticsService
{
    public function authorizedPlayer(User $user): ?Player
    {
        if (
            ! $user->hasVerifiedEmail()
            || ! $user->profile_player_id
            || ! $user->group_statistics_player_id
            || (int) $user->profile_player_id
                !== (int) $user->group_statistics_player_id
        ) {
            return null;
        }

        $player = Player::query()
            ->whereKey($user->profile_player_id)
            ->where('is_active', true)
            ->whereNotExists(function ($query) use ($user) {
                $query->selectRaw('1')
                    ->from('users')
                    ->whereColumn(
                        'users.profile_player_id',
                        'players.id'
                    )
                    ->where('users.id', '<>', $user->id);
            })
            ->first();

        if (
            ! $player
            || ! $player->created_by
            || $player->created_by === (int) $user->id
        ) {
            return null;
        }

        return $player;
    }

    public function forUser(User $user): ?array
    {
        $player = $this->authorizedPlayer($user);

        if (! $player) {
            return null;
        }

        $groupPlays = Play::query()
            ->where('plays.created_by', $player->created_by);

        $personalPlays = (clone $groupPlays)
            ->whereHas('players', fn ($query) =>
                $query->where('players.id', $player->id)
            );

        $wins = (clone $personalPlays)
            ->whereNull('plays.team_result')
            ->whereHas('players', fn ($query) =>
                $query->where('players.id', $player->id)
                    ->where('play_player.is_winner', true)
            )
            ->count();

        $topGames = (clone $groupPlays)
            ->select('game_id')
            ->selectRaw('COUNT(*) AS times_played')
            ->groupBy('game_id')
            ->orderByDesc('times_played')
            ->orderBy('game_id')
            ->limit(10)
            ->with('game:id,name,image_url')
            ->get()
            ->map(fn (Play $play) => [
                'id' => $play->game->id,
                'name' => $play->game->name,
                'image_url' => $play->game->image_url,
                'times_played' => (int) $play->times_played,
            ])
            ->values()
            ->all();

        $recent = (clone $personalPlays)
            ->with([
                'game:id,name,image_url',
                'players' => fn ($query) =>
                    $query->where('players.id', $player->id)
                        ->select('players.id', 'players.name'),
            ])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'game_id', 'played_at', 'team_result'])
            ->map(fn (Play $play) => [
                'id' => $play->id,
                'played_at' => $play->played_at->format('Y-m-d'),
                'game_name' => $play->game->name,
                'image_url' => $play->game->image_url,
                'is_winner' => $play->team_result === null
                    && (bool) $play->players->first()?->pivot?->is_winner,
            ])
            ->values()
            ->all();

        return [
            'player_name' => $player->name,
            'player_color' => $player->color,
            'total_plays' => (clone $groupPlays)->count(),
            'unique_games' => (clone $groupPlays)
                ->distinct()
                ->count('game_id'),
            'personal_plays' => (clone $personalPlays)->count(),
            'personal_wins' => $wins,
            'top_games' => $topGames,
            'recent_plays' => $recent,
            ...app(GroupPlayerStatisticsService::class)
                ->summarize($player),
        ];
    }
}
