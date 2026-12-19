<?php

namespace App\Support;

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

        $games = PlayForm::registrationGames((int) $request->user()->id)
            ->get()
            ->map(
                function ($game) {
                    return [
                        'id' => $game->id,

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

        // Partida de una quedada sin votación: se registra para esa quedada.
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

                // Quedadas sin votación recientes, para elegir a cuál pertenece
                // una partida registrada desde fuera de la quedada.
                'meetupOptions' => PlayForm::meetupOptions((int) $request->user()->id),

                'selected_game_id' => $selectedGameId,
                'selected_player_id' => $selectedPlayerId,
                'submissionKey' => (string) Str::uuid(),
            ]
        );
    }
}
