<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use App\Support\MeetupPersonalLink;
use Illuminate\Http\RedirectResponse;

/**
 * El invitado pide crear su cuenta desde su enlace personal. Se usa el
 * correo que guardó el organizador: solo quien lo controle podrá registrarse.
 */
class GuestAccountController extends Controller
{
    public function store(
        string $token,
        int $invitation,
        string $credential,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);

        $player = self::invitablePlayer($guest->player_id, (int) $meetup->created_by);
        abort_if($player === null, 404);

        $owner = User::query()->findOrFail($meetup->created_by);
        $joinToken = $service->invite($owner, $player, (string) $player->contact_email, true);

        return redirect()->to(url('/join/'.$joinToken));
    }

    /** Jugador del organizador, activo, con correo y aún sin cuenta. */
    public static function invitablePlayer(?int $playerId, int $ownerId): ?Player
    {
        if ($playerId === null) {
            return null;
        }

        $player = Player::query()
            ->whereKey($playerId)
            ->where('created_by', $ownerId)
            ->where('is_active', true)
            ->first();

        if ($player === null || blank($player->contact_email)) {
            return null;
        }

        return User::query()->where('profile_player_id', $player->id)->exists() ? null : $player;
    }
}
