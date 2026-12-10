<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Player;
use App\Services\PlayerAccountLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Invitar a crear cuenta en Clover a un invitado directamente desde la
 * quedada, con el correo que el organizador ya tiene guardado.
 */
class MeetupGuestAccountController extends Controller
{
    public function store(
        Request $request,
        Meetup $meetup,
        int $invitation,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        abort_unless($meetup->created_by === $request->user()->id, 403);

        $guest = $meetup->invitations()->whereKey($invitation)->firstOrFail();

        $player = Player::query()
            ->whereKey($guest->player_id)
            ->where('created_by', $request->user()->id)
            ->firstOrFail();

        $email = $player->contact_email;

        if (! is_string($email) || trim($email) === '') {
            return back()->with('error', "Añade el correo de {$player->name} en su ficha para invitarle a crear su cuenta.");
        }

        $token = $service->invite($request->user(), $player, $email, true);

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('meetup_account_invitation', [
                'meetup_id' => $meetup->id,
                'invitation_id' => $guest->id,
                'player_id' => $player->id,
                'token' => $token,
            ])
            ->with('success', "Invitación a Clover lista para {$player->name}.");
    }
}
