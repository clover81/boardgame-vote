<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Próximas quedadas a las que han invitado al jugador ligado a una cuenta,
 * con su fase y la acción que toca. Se muestran igual en Inicio, Quedadas y
 * Votaciones, y cada una lleva a su invitación personal.
 */
class FriendInvitations
{
    private const TIMEZONE = 'Europe/Madrid';

    /**
     * @return list<array{id: int, name: string, starts_on: string, view: string, phase: string, action: string, url: string}>
     */
    public static function forUser(User $user): array
    {
        $player = app(GroupStatisticsService::class)->linkedPlayer($user);

        if ($player === null) {
            return [];
        }

        return array_values(Meetup::query()
            ->where('created_by', $player->created_by)
            ->whereIn('status', ['open', 'closed'])
            ->where('starts_on', '>=', now(self::TIMEZONE)->toDateString())
            ->whereHas('invitations', fn (Builder $query) => $query->where('player_id', $player->id))
            ->with(['invitations' => fn ($query) => $query->where('player_id', $player->id)])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->take(5)
            ->get()
            ->map(function (Meetup $meetup) {
                /** @var MeetupInvitation $guest */
                $guest = $meetup->invitations->first();
                $view = MeetupJourney::forGuest($meetup, $guest)->view();

                [$phase, $action] = match ($view) {
                    'attendance' => $meetup->acceptsResponses()
                        ? ['Confirmación abierta', $guest->hasResponded() ? 'Modificar asistencia' : 'Confirmar asistencia']
                        : ['Asistencia cerrada', 'Ver invitación'],
                    'poll' => ['Votación abierta', 'Votar'],
                    'results' => ['Juego elegido', 'Ver resultado'],
                    'play' => ['Partida', 'Ver partida'],
                    default => ['En preparación', 'Ver invitación'],
                };

                return [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->format('Y-m-d'),
                    'view' => $view,
                    'phase' => $phase,
                    'action' => $action,
                    'url' => '/group/activity/'.$meetup->id.'/invitation',
                ];
            })
            ->all());
    }
}
