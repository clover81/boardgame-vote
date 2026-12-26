<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\AccountDeletion;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perfil actualizado correctamente.']);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Se comprueba y se borra con la cuenta y sus colecciones bloqueadas:
        // lo que se guarde a la vez (una partida, un juego en una colección)
        // espera, y después impide el borrado en lugar de perderse.
        $blockers = DB::transaction(function () use ($user): array {
            AccountDeletion::lock((int) $user->id);

            $blockers = AccountDeletion::blockers((int) $user->id);
            if ($blockers === []) {
                $user->delete();
            }

            return $blockers;
        });

        if ($blockers !== []) {
            throw ValidationException::withMessages([
                'account' => AccountDeletion::message($blockers),
            ]);
        }

        // Tras borrar, sin renovar el token «recordarme»: guardarlo
        // volvería a crear la fila del usuario eliminado.
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
