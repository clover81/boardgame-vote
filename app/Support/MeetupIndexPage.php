<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Player;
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
            ->get()
            ->map(function (Meetup $meetup) {
                // Fase y votos de las que aún están en marcha; de las de la
                // última semana, solo si falta registrar la partida.
                $date = $meetup->starts_on->toDateString();
                $upcoming = $date >= now(self::TIMEZONE)->toDateString();
                $journey = in_array($meetup->status, ['open', 'closed'], true)
                    && $date >= now(self::TIMEZONE)->subDays(7)->toDateString()
                    ? MeetupJourney::forOrganizer($meetup)
                    : null;
                $phaseLabel = $upcoming
                    ? $journey?->phaseLabel()
                    : match (true) {
                        $journey?->phaseLabel() === 'Empate pendiente' => 'Empate pendiente',
                        (bool) $journey?->playPending() => 'Falta registrar partida',
                        default => null,
                    };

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
                    'progress_phase' => $upcoming ? $journey?->progressPhase() : null,
                    'vote_progress' => $upcoming ? $journey?->voteProgress() ?? [] : [],
                ];
            });

        return Inertia::render('meetups/index', [
            'meetups' => $meetups,
            // Sesiones de otros a las que le han invitado (cuenta de amigo).
            'invited' => FriendInvitations::forUser($request->user()),
            // Amigo que no organiza: ni sesiones ni jugadores propios.
            'guestOnly' => $meetups->isEmpty()
                && ! Player::query()->where('created_by', $request->user()->id)->exists(),
            'today' => now(self::TIMEZONE)->toDateString(),
        ]);
    }
}
