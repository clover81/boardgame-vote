<?php

namespace App\Http\Controllers;

use App\Models\Play;
use App\Models\Player;
use App\Services\GroupStatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupHistoryController extends Controller
{
    public function index(
        Request $request,
        GroupStatisticsService $service
    ): Response {
        $player = $service->authorizedPlayer($request->user());

        abort_unless($player, 403);

        $validated = $request->validate([
            'scope' => ['nullable', 'in:all,mine'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $scope = $validated['scope'] ?? 'all';
        $search = trim($validated['q'] ?? '');

        $query = Play::query()
            ->where('plays.created_by', $player->created_by);

        if ($scope === 'mine') {
            $query->whereHas('players', fn ($query) =>
                $query->where('players.id', $player->id)
            );
        }

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->whereHas('game', fn ($game) =>
                    $game->where('name', 'like', '%'.$search.'%')
                )->orWhereHas('expansion', fn ($expansion) =>
                    $expansion->where('name', 'like', '%'.$search.'%')
                );
            });
        }

        $plays = $query
            ->with([
                'game:id,name,image_url',
                'expansion:id,name',
                'players' => fn ($query) =>
                    $query->where(
                        'players.created_by',
                        $player->created_by
                    )->select([
                        'players.id',
                        'players.name',
                        'players.color',
                    ])->orderBy('players.name'),
            ])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->paginate(20, [
                'id',
                'game_id',
                'expansion_id',
                'played_at',
                'team_result',
            ])
            ->appends([
                'scope' => $scope,
                'q' => $search,
            ])
            ->through(fn (Play $play) => [
                'id' => $play->id,
                'played_at' => $play->played_at->format('Y-m-d'),
                'team_result' => $play->team_result,
                'game' => [
                    'id' => $play->game->id,
                    'name' => $play->game->name,
                    'image_url' => $play->game->image_url,
                ],
                'expansion' => $play->expansion
                    ? $play->expansion->only(['id', 'name'])
                    : null,
                'players' => $play->players
                    ->map(fn (Player $participant) => [
                        'id' => $participant->id,
                        'name' => $participant->name,
                        'color' => $participant->color,
                        'is_me' => $participant->id === $player->id,
                        'is_winner' =>
                            (bool) $participant->pivot->is_winner,
                    ])
                    ->values()
                    ->all(),
            ]);

        return Inertia::render('group/index', [
            'playerName' => $player->name,
            'plays' => $plays,
            'filters' => [
                'scope' => $scope,
                'q' => $search,
            ],
        ]);
    }
}
