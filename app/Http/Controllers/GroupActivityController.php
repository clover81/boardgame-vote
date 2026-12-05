<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Services\GroupActivityService;
use App\Services\GroupStatisticsService;
use App\Support\MeetupPersonalLink;
use Illuminate\Http\RedirectResponse;
use App\Services\GroupAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupActivityController extends Controller
{
    public function invitation(
        Request $request,
        int $meetup,
        GroupStatisticsService $access
    ): RedirectResponse {
        // Unlike the read-only preview, this action requires the actual
        // authenticated account to hold the verified player grant.
        $player = $access->authorizedPlayer($request->user());
        abort_unless($player !== null, 403);

        $session = Meetup::query()
            ->whereKey($meetup)
            ->where('created_by', $player->created_by)
            ->whereIn('status', ['open', 'closed'])
            ->firstOrFail();

        $guest = $session->invitations()
            ->where('player_id', $player->id)
            ->firstOrFail();

        return redirect()->to(MeetupPersonalLink::url($session, $guest));
    }

    public function index(
        Request $request,
        GroupAccessService $access,
        GroupActivityService $activity
    ): Response {
        $context = $access->resolve($request);
        $player = $context['player'];

        return Inertia::render('group/activity', [
            'playerName' => $player === null ? 'Organizador' : $player->name,
            'groupView' => $context['view'],
            ...$activity->forGroup($context['owner_id'], $player),
        ]);
    }
}
