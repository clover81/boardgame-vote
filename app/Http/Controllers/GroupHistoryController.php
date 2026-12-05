<?php

namespace App\Http\Controllers;

use App\Models\Play;
use App\Models\Player;
use App\Services\GroupAccessService;
use App\Services\GroupCatalogLinks;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class GroupHistoryController extends Controller
{
    public function index(
        Request $request,
        GroupAccessService $service
    ): Response {
        $context = $service->resolve($request);
        $player = $context['player'];
        $ownerId = $context['owner_id'];

        $validated = $request->validate([
            'scope' => ['nullable', 'in:all,mine'],
            'q' => ['nullable', 'string', 'max:150'],
            'year' => ['nullable', 'integer', 'between:1,9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'filter_player_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $scope = $player === null ? 'all' : ($validated['scope'] ?? 'all');
        $search = trim($validated['q'] ?? '');

        $year = isset($validated['year']) ? (int) $validated['year'] : null;
        $month = isset($validated['month']) ? (int) $validated['month'] : null;
        $filterPlayerId = isset($validated['filter_player_id'])
            ? (int) $validated['filter_player_id'] : null;

        $query = Play::query()
            ->where('plays.created_by', $ownerId);

        // Only players already visible in the shared history are offered.
        // This is a history filter, not an account preview or a new grant.
        $filterPlayers = Player::query()
            ->where('players.created_by', $ownerId)
            ->whereHas('plays', fn ($query) =>
                $query->where('plays.created_by', $ownerId)
            )
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name']);

        abort_if($filterPlayerId !== null
            && !$filterPlayers->contains('id', $filterPlayerId), 404);

        $dateBounds = (clone $query)->toBase()
            ->selectRaw('MIN(played_at) AS first_date, MAX(played_at) AS last_date')
            ->first();
        $years = [];
        if ($dateBounds?->first_date && $dateBounds->last_date) {
            $years = range(
                (int) substr((string) $dateBounds->last_date, 0, 4),
                (int) substr((string) $dateBounds->first_date, 0, 4)
            );
        }
        if ($year !== null && !in_array($year, $years, true)) {
            $years[] = $year;
            rsort($years, SORT_NUMERIC);
        }

        if ($year !== null) {
            $query->whereBetween('plays.played_at', [
                sprintf('%04d-01-01', $year),
                sprintf('%04d-12-31', $year),
            ]);
        }
        if ($month !== null) {
            $query->whereMonth('plays.played_at', $month);
        }
        if ($filterPlayerId !== null) {
            $query->whereHas('players', fn ($query) =>
                $query->where('players.id', $filterPlayerId)
                    ->where('players.created_by', $ownerId)
            );
        }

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

        $perPage = 20;
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min(LengthAwarePaginator::resolveCurrentPage(), $lastPage);

        $plays = $query
            ->with([
                'game:id,name,image_url',
                'expansion:id,name',
                'players' => fn ($query) =>
                    $query->where(
                        'players.created_by',
                        $ownerId
                    )->select([
                        'players.id',
                        'players.name',
                        'players.color',
                    ])->orderBy('players.name'),
            ])
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->paginate($perPage, [
                'id',
                'game_id',
                'expansion_id',
                'played_at',
                'team_result',
            ], page: $currentPage, total: $total)
            ->appends([
                'scope' => $scope,
                'q' => $search,
                'preview_player_id' => $context['view']['preview_player_id'],
                'year' => $year,
                'month' => $month,
                'filter_player_id' => $filterPlayerId,
            ]);

        $links = app(GroupCatalogLinks::class)->forGames(
            $ownerId, $plays->getCollection()->pluck('game_id')->all()
        );

        $plays->through(fn (Play $play) => [
                'id' => $play->id,
                'played_at' => $play->played_at->format('Y-m-d'),
                'team_result' => $play->team_result,
                'game' => [
                    'id' => $play->game->id,
                    'name' => $play->game->name,
                    'image_url' => $play->game->image_url,
                    'catalog_url' => $links[$play->game_id] ?? null,
                ],
                'expansion' => $play->expansion
                    ? $play->expansion->only(['id', 'name'])
                    : null,
                'players' => $play->players
                    ->map(fn ($participant) => [
                        'id' => $participant->id,
                        'name' => $participant->name,
                        'color' => $participant->color,
                        'is_me' => $player !== null && $participant->id === $player->id,
                        'is_winner' => $play->team_result === null
                            && (bool) $participant->pivot->is_winner,
                    ])
                    ->values()
                    ->all(),
            ]);

        return Inertia::render('group/index', [
            'playerName' => $player === null ? 'Organizador' : $player->name,
            'groupView' => $context['view'],
            'plays' => $plays,
            'filters' => [
                'scope' => $scope,
                'q' => $search,
                'year' => $year,
                'month' => $month,
                'filter_player_id' => $filterPlayerId,
            ],
            'filterOptions' => [
                'years' => $years,
                'players' => $filterPlayers,
            ],
        ]);
    }
}
