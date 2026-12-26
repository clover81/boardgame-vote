<?php

namespace App\Support;

use App\Models\Play;
use App\Models\Player;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario para editar una partida, con su versión para detectar
 * cambios simultáneos.
 */
final class PlayEditPage
{
    public static function render(Request $request, Play $play): Response
    {
        abort_unless(
            $play->created_by ===
                $request->user()->id,
            403
        );

        $play->load([
            'players',
            'game',
            'expansion',
        ]);

        $userId = (int) $request->user()->id;

        $games = PlayForm::editableGames($play, $userId)
            ->with([
                'expansions' => function ($query) use ($play) {
                    $query
                        ->where(fn ($expansions) => $expansions
                            ->where('is_active', true)
                            ->orWhere('id', $play->expansion_id))
                        ->orderBy('name');
                },
            ])
            ->orderBy('name')
            ->get()
            ->map(
                function ($game) {
                    return [
                        'id' => $game->id,

                        'name' => $game->name,

                        'image_url' => $game->image_url,

                        'uses_team_result' => $game->usesTeamResult(),

                        'expansions' => $game->expansions
                            ->map(
                                fn (
                                    $expansion
                                ) => [
                                    'id' => $expansion
                                        ->id,

                                    'name' => $expansion
                                        ->name,
                                ]
                            )
                            ->values(),
                    ];
                }
            )
            ->values();

        $players = Player::query()
            ->where('created_by', $userId)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        return Inertia::render(
            'plays/edit',
            [
                'pollReturn' => PlayReturn::editPoll($request, $play),
                'gameReturn' => PlayReturn::editGame($request, $play),
                'play' => [
                    'id' => $play->id,
                    'version' => PlayForm::editVersion($play),

                    'game_id' => $play->game_id,

                    'expansion_id' => $play->expansion_id,

                    'played_at' => $play
                        ->played_at
                        ->format(
                            'Y-m-d'
                        ),

                    'notes' => $play->notes,

                    'team_result' => $play->team_result,

                    // Puntuaciones guardadas: por jugador o del equipo.
                    'scores' => (object) PlayScores::ofPlay($play),
                    'team_score' => PlayScores::present($play->team_score),
                    // Modalidad ya registrada (equipo, individual o ninguna):
                    // manda sobre la clasificación actual del juego.
                    'saved_team_mode' => PlayScores::savedTeamMode($play),

                    // Solo las partidas manuales eligen sesión; las de una
                    // votación siguen la suya.
                    'is_manual' => $play->poll_id === null,
                    'meetup_id' => $play->meetup_id,

                    'player_ids' => $play->players
                        ->pluck('id')
                        ->values(),

                    'winner_player_ids' => $play->players
                        ->filter(fn ($player) => $play->isIndividualWinner($player))
                        ->pluck('id')
                        ->values(),
                ],

                'games' => $games,

                'players' => $players,

                'meetupOptions' => $play->poll_id === null
                    ? PlayForm::meetupOptions($userId, $play->meetup_id)
                    : [],
            ]
        );
    }
}
