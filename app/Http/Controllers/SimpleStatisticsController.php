<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Play;
use App\Models\Poll;
use App\Support\PollDecision;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type GameSummary array{
 *     id: int, name: string, image_url: string|null, times_played: int, last_played_at: string|null
 * }
 */
class SimpleStatisticsController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = (int) $request->user()->id;

        $playsByGame = Play::query()
            ->where('created_by', $userId)
            ->select('game_id')
            ->selectRaw('COUNT(*) AS times_played, MAX(played_at) AS last_played_at')
            ->groupBy('game_id')
            ->toBase()
            ->get()
            ->keyBy('game_id');

        // Juegos activos de colecciones propias, sin duplicar los compartidos.
        $games = Game::query()
            ->select(['id', 'name', 'image_url'])
            ->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $userId))
            ->orderBy('name')
            ->get()
            ->map(function (Game $game) use ($playsByGame) {
                $summary = $playsByGame->get($game->id);

                return [
                    'id' => $game->id,
                    'name' => $game->name,
                    'image_url' => $game->image_url,
                    'times_played' => (int) ($summary->times_played ?? 0),
                    'last_played_at' => $summary === null
                        ? null
                        : substr((string) $summary->last_played_at, 0, 10),
                ];
            });

        $playedGames = $games->filter(fn (array $game) => $game['times_played'] > 0);
        $notRecordedGames = $games->filter(fn (array $game) => $game['times_played'] === 0);

        $mostPlayed = $playedGames
            ->sort(function (array $a, array $b) {
                $byPlays = $b['times_played'] <=> $a['times_played'];
                if ($byPlays !== 0) {
                    return $byPlays;
                }
                $byDate = strcmp($b['last_played_at'] ?? '', $a['last_played_at'] ?? '');

                return $byDate !== 0 ? $byDate : strcasecmp($a['name'], $b['name']);
            })
            ->take(10)
            ->values();

        return Inertia::render('statistics/index', [
            'summary' => [
                'total_plays' => (int) $playsByGame->sum('times_played'),
                'games_count' => $games->count(),
                'games_with_plays' => $playedGames->count(),
                'games_without_plays' => $notRecordedGames->count(),
            ],
            'mostPlayed' => $mostPlayed,
            'unpickedGames' => $this->unpickedGames($userId, $notRecordedGames->keyBy('id')->all()),
        ]);
    }

    /**
     * @param  array<int, GameSummary>  $availableGames
     * @return list<array{
     *     id: int, name: string, image_url: string|null, times_played: int, last_played_at: string|null,
     *     last_poll_id: int, poll_count: int
     * }>
     */
    private function unpickedGames(int $userId, array $availableGames): array
    {
        if ($availableGames === []) {
            return [];
        }

        $polls = Poll::query()
            ->where('created_by', $userId)
            ->where('status', 'closed')
            ->whereNull('tie_break_for_poll_id')
            // Una votación sin juegos pendientes no puede cambiar las sugerencias.
            // Para decidir el ganador se conservan todos los candidatos de las demás.
            ->whereHas('candidates', fn ($query) => $query
                ->whereIntegerInRaw('game_id', array_keys($availableGames)))
            // Carga agrupada para evitar consultas por cada empate.
            ->with([
                'candidates:id,poll_id,game_id',
                'tieBreakPoll' => fn ($query) => $query->where('created_by', $userId)
                    ->select(['id', 'tie_break_for_poll_id', 'status']),
                'tieBreakPoll.candidates:id,poll_id,game_id',
                'tieBreakPoll.candidates.game:id,name',
            ])
            ->latest('id')
            ->get(['id', 'status', 'single_choice', 'ranking_slots', 'tie_break_for_poll_id', 'tie_break_draw_winner_game_id', 'scoring_version']);

        $counts = PollDecision::voteCountsWithTieBreaks($polls);
        $winners = [];
        $suggestions = [];

        foreach ($polls as $poll) {
            $winnerId = PollDecision::resolve($poll, $counts, tieBreakVoteCounts: $counts)['winner_id'];
            if ($winnerId === null) {
                continue;
            }

            foreach ($poll->candidates as $candidate) {
                $gameId = $candidate->game_id;
                if ($candidate->id === $winnerId) {
                    $winners[$gameId] = true;

                    continue;
                }
                if (! isset($availableGames[$gameId])) {
                    continue;
                }

                $suggestions[$gameId] ??= [
                    ...$availableGames[$gameId],
                    'last_poll_id' => $poll->id,
                    'poll_count' => 0,
                ];
                $suggestions[$gameId]['poll_count']++;
            }
        }

        return array_values(array_diff_key($suggestions, $winners));
    }
}
