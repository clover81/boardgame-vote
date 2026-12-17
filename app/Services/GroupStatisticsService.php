<?php

namespace App\Services;

use App\Models\Play;
use App\Models\Player;
use App\Models\User;

/**
 * @phpstan-import-type RankingRow from GroupPlayerStatisticsService
 * @phpstan-import-type Companion from GroupPlayerStatisticsService
 *
 * @phpstan-type GroupStatistics array{
 *     player_name: string, player_color: string|null, total_plays: int, unique_games: int,
 *     personal_plays: int, personal_wins: int,
 *     top_games: array<int, array{id: int, name: string, image_url: string|null, times_played: int, catalog_url: string|null}>,
 *     recent_plays: array<int, array{
 *         id: int, played_at: string, game_id: int, game_name: string, image_url: string|null,
 *         is_winner: bool, catalog_url: string|null
 *     }>,
 *     ranking: array<int, RankingRow>, companions: array<int, Companion>
 * }
 */
class GroupStatisticsService
{
    public function authorizedPlayer(User $user): ?Player
    {
        if (
            ! $user->group_statistics_player_id
            || (int) $user->profile_player_id
                !== (int) $user->group_statistics_player_id
        ) {
            return null;
        }

        return $this->currentPlayer($user, requireStatistics: true);
    }

    /**
     * Jugador de un amigo ligado a esta cuenta, con el correo confirmado.
     * Basta para ver sus propias invitaciones; las estadísticas del grupo
     * necesitan además que el organizador las comparta (authorizedPlayer).
     */
    public function linkedPlayer(User $user): ?Player
    {
        return $this->currentPlayer($user, requireStatistics: false);
    }

    private function currentPlayer(User $user, bool $requireStatistics): ?Player
    {
        if (! $user->hasVerifiedEmail() || ! $user->profile_player_id) {
            return null;
        }

        $player = Player::query()
            ->whereKey($user->profile_player_id)
            ->where('is_active', true)
            // La cuenta pudo cambiar después de cargar el usuario de la petición.
            ->whereExists(function ($query) use ($user, $requireStatistics) {
                $query->selectRaw('1')
                    ->from('users')
                    ->where('users.id', $user->id)
                    ->whereNotNull('users.email_verified_at')
                    ->whereColumn('users.profile_player_id', 'players.id');

                if ($requireStatistics) {
                    $query->whereColumn('users.group_statistics_player_id', 'players.id');
                }
            })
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

    /** @return GroupStatistics|null */
    public function forUser(User $user): ?array
    {
        $player = $this->authorizedPlayer($user);

        if (! $player) {
            return null;
        }

        return $this->forGroup((int) $player->created_by, $player);
    }

    /** @return GroupStatistics */
    public function forGroup(int $ownerId, ?Player $player = null): array
    {
        abort_if($player !== null && $player->created_by !== $ownerId, 403);

        $groupPlays = Play::query()
            ->where('plays.created_by', $ownerId);

        $personalPlays = $player === null ? null : (clone $groupPlays)
            ->whereHas('players', fn ($query) => $query->where('players.id', $player->id)
            );

        $totals = (clone $groupPlays)->toBase()
            ->selectRaw('COUNT(*) AS total_plays, COUNT(DISTINCT plays.game_id) AS unique_games')
            ->firstOrFail();

        // La clasificación ya cuenta las participaciones y victorias individuales.
        $summary = app(GroupPlayerStatisticsService::class)->summarizeForGroup($ownerId, $player);
        $personal = $player === null ? null : collect($summary['ranking'])->firstWhere('id', $player->id);

        // Los empates en el límite de diez se deciden por nombre, el mismo
        // orden con el que se muestran, no por el identificador interno.
        $topGames = (clone $groupPlays)
            ->join('games', 'games.id', '=', 'plays.game_id')
            ->select('plays.game_id')
            ->selectRaw('COUNT(*) AS times_played')
            ->groupBy('plays.game_id', 'games.name')
            ->orderByDesc('times_played')
            ->orderBy('games.name')
            ->orderBy('plays.game_id')
            ->limit(10)
            ->with('game:id,name,image_url')
            ->get()
            ->map(fn (Play $play) => [
                'id' => $play->game->id,
                'name' => $play->game->name,
                'image_url' => $play->game->image_url,
                'times_played' => (int) $play->getAttribute('times_played'),
            ])
            ->values()
            ->all();

        $recent = (clone ($personalPlays ?? $groupPlays))
            ->with('game:id,name,image_url')
            ->when($player !== null, fn ($query) => $query->with([
                'players' => fn ($query) => $query->where('players.id', $player->id)
                    ->select('players.id', 'players.name'),
            ]))
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'game_id', 'played_at', 'team_result'])
            ->map(fn (Play $play) => [
                'id' => $play->id,
                'played_at' => $play->played_at->format('Y-m-d'),
                'game_id' => $play->game_id,
                'game_name' => $play->game->name,
                'image_url' => $play->game->image_url,
                'team_result' => $play->team_result,
                'is_winner' => $player !== null && $play->team_result === null
                    && (bool) $play->players->first()?->pivot->is_winner,
            ])
            ->values()
            ->all();

        $links = app(GroupCatalogLinks::class)->forGames($ownerId, [
            ...array_column($topGames, 'id'),
            ...array_column($recent, 'game_id'),
        ]);

        $topGames = array_map(fn (array $game) => [
            ...$game, 'catalog_url' => $links[$game['id']] ?? null,
        ], $topGames);
        $recent = array_map(fn (array $play) => [
            ...$play, 'catalog_url' => $links[$play['game_id']] ?? null,
        ], $recent);

        return [
            'player_name' => $player === null ? 'Organizador' : $player->name,
            'player_color' => $player?->color,
            'total_plays' => (int) $totals->total_plays,
            'unique_games' => (int) $totals->unique_games,
            'personal_plays' => $personal['total_plays'] ?? 0,
            'personal_wins' => $personal['wins'] ?? 0,
            'top_games' => $topGames,
            'recent_plays' => $recent,
            ...$summary,
        ];
    }
}
