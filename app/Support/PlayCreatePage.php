<?php

namespace App\Support;

use App\Models\Play;
use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario para registrar una partida a mano.
 */
final class PlayCreatePage
{
    public static function render(Request $request): Response
    {
        /*
    |--------------------------------------------------------------------------
    | Juegos
    |--------------------------------------------------------------------------
    */

        $userId = (int) $request->user()->id;
        $gameModels = PlayForm::registrationGames($userId)->get();

        // Cuándo se jugó por última vez cada juego y cuántas veces: la lista
        // muestra primero los recientes para no tener que buscarlos.
        $playStats = Play::query()
            ->where('created_by', $userId)
            ->whereIn('game_id', $gameModels->modelKeys())
            ->groupBy('game_id')
            ->selectRaw('game_id, max(played_at) as last_played_on, count(*) as plays_count')
            ->get()
            ->keyBy('game_id');

        $games = $gameModels
            ->map(
                function ($game) use ($playStats) {
                    $stats = $playStats->get($game->id);

                    return [
                        'id' => $game->id,

                        'last_played_on' => $stats === null
                            ? null
                            : substr((string) $stats->getAttribute('last_played_on'), 0, 10),

                        'plays_count' => $stats === null
                            ? 0
                            : (int) $stats->getAttribute('plays_count'),

                        'name' => $game->name,

                        'image_url' => $game->image_url,

                        'uses_team_result' => $game->usesTeamResult(),

                        'expansions' => $game
                            ->expansions
                            ->map(
                                fn ($expansion) => [
                                    'id' => $expansion->id,

                                    'name' => $expansion->name,
                                ]
                            )
                            ->values(),
                    ];
                }
            )
            ->values();

        /*
    |--------------------------------------------------------------------------
    | Jugadores
    |--------------------------------------------------------------------------
    */

        $players = Player::query()
            ->where('created_by', $request->user()->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        /*
    |--------------------------------------------------------------------------
    | Juego preseleccionado
    |--------------------------------------------------------------------------
    |
    | Esto nos permitirá entrar desde la ficha:
    |
    | /plays/create?game_id=4
    |
    */

        $selectedGameId =
            $request->integer(
                'game_id'
            ) ?: null;

        /*
     * No aceptamos un ID que no forme parte
     * de los juegos disponibles.
     */
        if (
            $selectedGameId !== null &&
            ! $games->contains(
                'id',
                $selectedGameId
            )
        ) {
            $selectedGameId = null;
        }

        // Solo preseleccionar jugadores activos de la cuenta actual.
        $selectedPlayerId = $request->integer('player_id') ?: null;
        if (
            $selectedPlayerId !== null &&
            ! $players->contains('id', $selectedPlayerId)
        ) {
            $selectedPlayerId = null;
        }

        // Partida de una sesión sin votación: se registra para esa sesión.
        $meetup = $request->filled('meetup')
            ? PlayForm::skipVotingMeetup((int) $request->user()->id, $request->integer('meetup'))
            : null;

        return Inertia::render(
            'plays/create-manual',
            [
                'games' => $games,

                'players' => $players,

                'meetup' => $meetup === null ? null : [
                    'id' => $meetup->id,
                    'name' => $meetup->name,
                    'starts_on' => $meetup->starts_on->toDateString(),
                ],

                // Sesiones sin votación recientes, para elegir a cuál pertenece
                // una partida registrada desde fuera de la sesión.
                'meetupOptions' => PlayForm::meetupOptions((int) $request->user()->id),

                'selected_game_id' => $selectedGameId,
                'selected_player_id' => $selectedPlayerId,
                'submissionKey' => (string) Str::uuid(),
            ]
        );
    }
}
