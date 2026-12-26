<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use Illuminate\Database\Eloquent\Builder;

/**
 * Datos compartidos por los formularios de registrar y editar partidas.
 */
final class PlayForm
{
    /** @return Builder<Game> */
    public static function registrationGames(int $userId): Builder
    {
        return Game::query()
            ->select(['id', 'name', 'image_url', 'game_mode', 'game_modes'])
            ->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $userId))
            ->with(['expansions' => fn ($query) => $query
                ->select(['id', 'game_id', 'name'])
                ->where('is_active', true)
                ->orderBy('name')])
            ->orderBy('name');
    }

    /** @return Builder<Game> */
    public static function editableGames(Play $play, int $userId): Builder
    {
        return Game::query()->where(fn ($query) => $query
            ->whereKey($play->game_id)
            ->orWhereHas('collections', fn ($collections) => $collections
                ->where('game_collections.created_by', $userId)));
    }

    /**
     * Sesiones sin votación recientes del propietario, para elegir a cuál
     * pertenece una partida manual. La ya asociada se incluye siempre.
     *
     * @return list<array{id: int, name: string, starts_on: string}>
     */
    public static function meetupOptions(int $userId, ?int $currentMeetupId = null): array
    {
        return array_values(Meetup::query()
            ->where('created_by', $userId)
            ->where(fn ($query) => $query
                ->where(fn ($compatible) => $compatible
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->whereBetween('starts_on', [
                        now('Europe/Madrid')->subDays(30)->toDateString(),
                        now('Europe/Madrid')->addDay()->toDateString(),
                    ]))
                ->when($currentMeetupId !== null, fn ($current) => $current->orWhere('id', $currentMeetupId)))
            ->chronological(latestFirst: true)
            ->get(['id', 'name', 'starts_on'])
            ->map(fn (Meetup $option) => [
                'id' => $option->id,
                'name' => $option->name,
                'starts_on' => $option->starts_on->toDateString(),
            ])
            ->all());
    }

    /**
     * Sesión propia sin votación, abierta o cerrada, a la que se puede
     * asociar una partida manual.
     */
    public static function skipVotingMeetup(int $userId, int $meetupId): ?Meetup
    {
        return Meetup::query()
            ->whereKey($meetupId)
            ->where('created_by', $userId)
            ->where('skip_voting', true)
            ->whereIn('status', ['open', 'closed'])
            ->first();
    }

    public static function editVersion(Play $play): string
    {
        // Las victorias pueden cambiar en la tabla intermedia sin tocar updated_at.
        $participants = [];
        foreach ($play->players as $player) {
            $participants[$player->id] = [
                (bool) data_get($player, 'pivot.is_winner'),
                PlayScores::canonical(data_get($player, 'pivot.score')),
            ];
        }
        ksort($participants);

        return hash_hmac('sha256', json_encode([
            'play-edit', $play->id, $play->poll_id, $play->meetup_id,
            $play->game_id, $play->expansion_id, $play->played_at->toDateString(),
            $play->notes, $play->team_result, PlayScores::canonical($play->team_score), $participants,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /**
     * @param  array<int, int|string>  $playerIds
     * @param  array<int, int|string>  $winnerIds
     * @param  array<int, string|null>  $scores  Puntuación por jugador (nula si no tiene).
     * @return array<int, array{is_winner: bool, score: string|null}>
     */
    public static function playerWinnerSync(
        array $playerIds,
        array $winnerIds,
        array $scores = [],
    ): array {
        $winners = array_fill_keys($winnerIds, true);
        $result = [];

        foreach ($playerIds as $playerId) {
            $id = (int) $playerId;
            $result[$id] = [
                'is_winner' => isset($winners[$id]),
                'score' => $scores[$id] ?? null,
            ];
        }

        return $result;
    }
}
