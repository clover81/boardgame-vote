<?php

namespace App\Http\Controllers;

use App\Services\GroupAccessService;
use App\Services\GroupStatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupStatisticsController extends Controller
{
    public function index(
        Request $request,
        GroupAccessService $access,
        GroupStatisticsService $statistics
    ): Response {
        $context = $access->resolve($request);

        return Inertia::render('group/statistics', [
            'groupView' => $context['view'],
            'groupStatistics' => $statistics->forGroup(
                $context['owner_id'],
                $context['player']
            ),
        ]);
    }
}
