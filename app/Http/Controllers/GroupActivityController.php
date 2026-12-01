<?php

namespace App\Http\Controllers;

use App\Services\GroupActivityService;
use App\Services\GroupStatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupActivityController extends Controller
{
    public function index(
        Request $request,
        GroupStatisticsService $access,
        GroupActivityService $activity
    ): Response {
        $player = $access->authorizedPlayer(
            $request->user()
        );

        abort_unless($player, 403);

        return Inertia::render('group/activity', [
            'playerName' => $player->name,
            ...$activity->forPlayer($player),
        ]);
    }
}
