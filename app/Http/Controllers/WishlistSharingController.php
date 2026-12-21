<?php

namespace App\Http\Controllers;

use App\Services\GroupStatisticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * El amigo con cuenta decide si su organizador ve su lista «Me apetece
 * jugar» en su ficha de jugador. Solo tiene sentido si la cuenta está
 * ligada a un jugador de otro organizador.
 */
class WishlistSharingController extends Controller
{
    public function update(Request $request, GroupStatisticsService $statistics): RedirectResponse
    {
        $validated = $request->validate(['shared' => ['required', 'boolean']]);
        $user = $request->user();

        abort_if($statistics->linkedPlayer($user) === null, 403);

        $user->forceFill(['share_wishlist' => (bool) $validated['shared']])->save();

        return back();
    }
}
