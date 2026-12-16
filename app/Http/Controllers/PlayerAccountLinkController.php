<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Services\PlayerAccountLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlayerAccountLinkController extends Controller
{
    private function authorizeOwner(
        Request $request,
        Player $player
    ): void {
        abort_unless(
            $player->created_by === (int) $request->user()->id,
            403
        );
    }

    private function panelVersion(Request $request): ?string
    {
        if (! $request->headers->has('X-Inertia') && ! $request->has('account_version')) {
            return null;
        }

        $validated = $request->validate([
            'account_version' => ['required', 'string', 'size:64'],
        ], [
            'account_version.required' => 'Actualiza la ficha antes de gestionar la cuenta.',
        ]);

        return $validated['account_version'];
    }

    public function invite(
        Request $request,
        Player $player,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        $this->authorizeOwner($request, $player);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'share_statistics' => ['required', 'boolean'],
        ]);

        $token = $service->invite(
            $request->user(),
            $player,
            $validated['email'],
            (bool) $validated['share_statistics'],
            $this->panelVersion($request)
        );

        return redirect()
            ->route('players.show', $player)
            ->with('player_account_invitation', [
                'player_id' => $player->id,
                'token' => $token,
            ])
            ->with('success', 'Invitación personal generada.');
    }

    public function update(
        Request $request,
        Player $player,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        $this->authorizeOwner($request, $player);

        $validated = $request->validate([
            'share_statistics' => ['required', 'boolean'],
        ]);

        $service->updateAccess(
            $request->user(),
            $player,
            (bool) $validated['share_statistics'],
            $this->panelVersion($request)
        );

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Permisos actualizados.');
    }

    public function revokeInvitation(
        Request $request,
        Player $player,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        $this->authorizeOwner($request, $player);

        $service->revokeInvitation($request->user(), $player, $this->panelVersion($request));

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Invitación revocada.');
    }

    public function unlink(
        Request $request,
        Player $player,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        $this->authorizeOwner($request, $player);

        $service->unlink($request->user(), $player, $this->panelVersion($request));

        return redirect()
            ->route('players.show', $player)
            ->with('success', 'Cuenta desvinculada.');
    }

    public function accept(
        Request $request,
        string $token,
        PlayerAccountLinkService $service
    ): RedirectResponse {
        $service->accept($request->user(), $token);

        return redirect()
            ->route('statistics.index')
            ->with('success', 'Tu cuenta ya está vinculada al grupo.');
    }
}
