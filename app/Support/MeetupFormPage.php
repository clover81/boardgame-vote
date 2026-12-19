<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario de quedada para crear, editar o duplicar.
 */
final class MeetupFormPage
{
    private const TIMEZONE = MeetupForm::TIMEZONE;

    public static function create(Request $request): Response
    {
        return Inertia::render('meetups/create', [
            'players' => Player::query()
                ->where('created_by', $request->user()->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'color']),
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
        ]);
    }

    public static function edit(Request $request, Meetup $meetup): Response
    {
        $invitations = $meetup->invitations()->get();

        $playerIds = $invitations
            ->whereNotNull('player_id')
            ->pluck('player_id')
            ->values()
            ->all();

        $protectedPlayerIds = $invitations
            ->whereNotNull('player_id')
            ->whereNotNull('responded_at')
            ->pluck('player_id')
            ->values()
            ->all();

        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhereIn('id', $playerIds)
            )
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return Inertia::render('meetups/create', [
            'players' => $players,
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
            'initial' => MeetupForm::defaults($meetup, $playerIds),
            'editingId' => $meetup->id,
            'lockedActivities' => MeetupForm::activitiesLocked($meetup),
            'protectedPlayerIds' => $protectedPlayerIds,
            'hasResponses' => $invitations->contains(
                fn ($guest) => $guest->hasResponded()
            ),
        ]);
    }

    public static function duplicate(Request $request, Meetup $meetup): Response
    {
        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        $playerIds = $meetup->invitations()
            ->whereIn('player_id', $players->pluck('id')->all())
            ->pluck('player_id')
            ->all();

        return Inertia::render('meetups/create', [
            'players' => $players,
            'today' => now(self::TIMEZONE)->toDateString(),
            'submissionKey' => (string) Str::uuid(),
            'initial' => MeetupForm::defaults($meetup, $playerIds, true),
            'duplicating' => true,
            'duplicatingFromId' => $meetup->id,
        ]);
    }
}
