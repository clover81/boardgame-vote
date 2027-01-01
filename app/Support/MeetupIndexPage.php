<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Player;
use App\Support\Availability\AvailabilityPollList;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sesiones que organiza el usuario, con la fase y los votos de las que
 * siguen en marcha, y las de otros a las que le han invitado.
 */
final class MeetupIndexPage
{
    private const TIMEZONE = MeetupForm::TIMEZONE;

    public static function render(Request $request): Response
    {
        $meetups = Meetup::query()
            ->where('created_by', $request->user()->id)
            ->withCount([
                'invitations',
                'invitations as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
            ])
            ->chronological(latestFirst: true)
            ->get();

        // Partidas registradas y sesiones completadas de todas, también las
        // antiguas: tres consultas en total, sin el recorrido de cada una.
        $tally = MeetupPlayTally::forMeetups($meetups);

        $meetups = $meetups
            ->map(function (Meetup $meetup) use ($tally) {
                // Fase y votos de las que aún están en marcha. Pasadas, la
                // misma regla que su ficha: empates y partidas por registrar
                // solo la primera semana (con el recorrido, salvo si ya está
                // completada); después, sin recorrido ni recordatorios.
                ['played' => $played, 'resolved' => $resolved, 'completed' => $completed] = $tally[$meetup->id];
                $upcoming = ! $meetup->hasPassed();
                $recent = MeetupJourney::inRegistrationWindow($meetup);
                $journey = in_array($meetup->status, ['open', 'closed'], true)
                    && ($upcoming || (! $completed && $recent))
                    ? MeetupJourney::forOrganizer($meetup)
                    : null;
                $phaseLabel = $upcoming
                    ? $journey?->phaseLabel()
                    : (in_array($meetup->status, ['open', 'closed'], true) ? MeetupJourney::pastLabel(
                        inRegistrationWindow: $recent,
                        tied: (bool) $journey?->tiePending(),
                        playPending: (bool) $journey?->playPending(),
                        completed: $completed,
                        played: $played,
                    ) : null);

                return [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->toDateString(),
                    'first_game_time' => $meetup->first_game_time,
                    'status' => $meetup->status,
                    'accepting_responses' => $meetup->acceptsResponses(),
                    'has_second_game' => $meetup->has_second_game,
                    'has_dinner' => $meetup->has_dinner,
                    'invitations_count' => $meetup->invitations_count,
                    'responded_count' => (int) $meetup->getAttribute('responded_count'),
                    'phase_label' => $phaseLabel,
                    'completed' => $completed,
                    'played_count' => $played,
                    'resolved_slots' => $resolved,
                    'progress_phase' => $upcoming ? $journey?->progressPhase() : null,
                    'vote_progress' => $upcoming ? $journey?->voteProgress() ?? [] : [],
                ];
            });

        return Inertia::render('meetups/index', [
            'meetups' => $meetups,
            // Sesiones de otros a las que le han invitado (cuenta de amigo).
            'invited' => FriendInvitations::forUser($request->user()),
            'availability' => AvailabilityPollList::forUser($request->user()),
            // Amigo que no organiza: ni sesiones ni jugadores propios.
            'guestOnly' => $meetups->isEmpty()
                && ! Player::query()->where('created_by', $request->user()->id)->exists(),
            'today' => now(self::TIMEZONE)->toDateString(),
        ]);
    }
}
