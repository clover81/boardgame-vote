<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * El organizador marca qué jugador de su colección es él. Así puede
 * apuntarse y votar en sus propias quedadas como un invitado más, y recibe
 * esos avisos en los móviles donde activó las notificaciones de su cuenta.
 */
class PlayerSelfController extends Controller
{
    public function store(Request $request, Player $player): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((int) $player->created_by === (int) $user->id && $player->is_active, 403);

        $user->forceFill(['self_player_id' => $player->id])->save();

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Listo: en tus quedadas apareces como '.$player->name.'.');
    }

    public function destroy(Request $request, Player $player): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((int) $player->created_by === (int) $user->id, 403);

        if ((int) $user->self_player_id === $player->id) {
            $user->forceFill(['self_player_id' => null])->save();
        }

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Este jugador ya no está marcado como tú.');
    }
}
