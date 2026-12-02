<?php

namespace App\Http\Controllers;

use App\Services\GroupActivityService;
use App\Services\GroupAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupActivityController extends Controller
{
    public function index(
        Request $request,
        GroupAccessService $access,
        GroupActivityService $activity
    ): Response {
        $context = $access->resolve($request);
        $player = $context['player'];

        return Inertia::render('group/activity', [
            'playerName' => $player?->name ?? 'Organizador',
            'groupView' => $context['view'],
            ...$activity->forGroup($context['owner_id'], $player),
        ]);
    }
}
