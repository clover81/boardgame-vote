<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Próximas sesiones a las que han invitado al jugador ligado a una cuenta,
 * con su fase y la acción que toca. Se muestran igual en Inicio, Sesiones y
 * Votaciones, y cada una lleva a su invitación personal.
 */
class FriendInvitations
{
    private const TIMEZONE = 'Europe/Madrid';

    /**
     * @return list<array{id: int, name: string, starts_on: string, first_game_time: string|null, view: string, phase: string, action: string, pending: bool, url: string}>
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
            ->chronological()
            ->take(5)
            ->get()
            ->map(function (Meetup $meetup) {
                /** @var MeetupInvitation $guest */
                $guest = $meetup->invitations->first();
                $journey = MeetupJourney::forGuest($meetup, $guest);
                $view = $journey->view();

                // Quien votó ve su votación también cerrada: ya es el resultado.
                if ($view === 'poll' && $journey->phase !== 'voting') {
                    $view = 'results';
                }

                // pending: le toca hacer algo (confirmar asistencia o votar).
                [$phase, $action, $pending] = match ($view) {
                    'attendance' => $meetup->acceptsResponses()
                        ? ($guest->hasResponded()
                            ? ['Confirmación abierta', 'Modificar asistencia', false]
                            : ['Confirmación abierta', 'Confirmar asistencia', true])
                        : ['Asistencia cerrada', 'Ver invitación', false],
                    'poll' => $journey->votePending()
                        ? ['Votación abierta', 'Votar', true]
                        : ['Votación abierta · Ya has votado', 'Modificar voto', false],
                    'results' => ['Juego elegido', 'Ver resultado', false],
                    'play' => ['Partida', 'Ver partida', false],
                    default => ['En preparación', 'Ver invitación', false],
                };

                return [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->format('Y-m-d'),
                    'first_game_time' => $meetup->first_game_time,
                    'view' => $view,
                    'phase' => $phase,
                    'action' => $action,
                    'pending' => $pending,
                    'url' => '/group/activity/'.$meetup->id.'/invitation',
                ];
            })
            ->all());
    }
}
