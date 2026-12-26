<?php

namespace App\Support;

use App\Models\Play;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Historial de partidas del usuario con sus totales.
 */
final class PlayIndexPage
{
    public static function render(Request $request): Response
    {
        $plays = Play::query()
            ->where(
                'created_by',
                $request->user()->id
            )
            ->with([
                'game:id,name,image_url',
                'players' => fn ($query) => $query->select('players.id', 'players.name'),
                'expansion:id,name',
                'poll' => fn ($query) => $query
                    ->where('created_by', $request->user()->id)
                    ->select('id', 'name'),
            ])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->get(['id', 'game_id', 'expansion_id', 'poll_id', 'played_at', 'notes', 'team_result', 'team_score']);

        $uniqueGames = $plays
            ->pluck('game_id')
            ->unique()
            ->count();

        $uniquePlayers = $plays
            ->flatMap(
                fn ($play) => $play->players->pluck('id')
            )
            ->unique()
            ->count();

        return Inertia::render('plays/index', [
            'plays' => $plays
                ->map(function ($play) {
                    return [
                        'id' => $play->id,

                        'played_at' => $play
                            ->played_at
                            ->format('Y-m-d'),

                        'notes' => $play->notes,

                        'team_result' => $play->team_result,

                        'team_score' => PlayScores::present($play->team_score),

                        'poll' => $play->poll?->only(['id', 'name']),

                        'game' => [
                            'id' => $play->game->id,

                            'name' => $play->game->name,

                            'image_url' => $play
                                ->game
                                ->image_url,
                        ],

                        'expansion' => $play->expansion
                            ? [
                                'id' => $play
                                    ->expansion
                                    ->id,

                                'name' => $play
                                    ->expansion
                                    ->name,
                            ]
                            : null,

                        'players' => $play->players
                            ->map(
                                fn ($player) => [
                                    'id' => $player->id,

                                    'name' => $player->name,

                                    'is_winner' => $play->isIndividualWinner($player),

                                    'score' => PlayScores::participantScore($player),
                                ]
                            )
                            ->values(),
                    ];
                })
                ->values(),

            'stats' => [
                'total_plays' => $plays->count(),

                'unique_games' => $uniqueGames,

                'unique_players' => $uniquePlayers,
            ],
        ]);
    }
}
