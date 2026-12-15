<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\CreateNewUser;
use App\Models\Player;
use App\Models\User;
use App\Services\GuestPushSender;
use App\Support\PushSubscriptionRegistrar;
use App\Support\UiPalette;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlayerInvitationController extends Controller
{
    /** @return array{Player, \stdClass} */
    private function invitation(
        string $token,
        bool $lock = false
    ): array {
        abort_unless(
            preg_match('/\A[a-f0-9]{64}\z/', $token) === 1,
            404
        );

        $hash = hash('sha256', $token);

        $initial = DB::table('player_account_invitations')
            ->where('token_hash', $hash)
            ->first();

        abort_unless($initial !== null, 404);

        $playerQuery = Player::query()
            ->whereKey($initial->player_id);

        if ($lock) {
            $playerQuery->lockForUpdate();
        }

        $player = $playerQuery->firstOrFail();

        $query = DB::table('player_account_invitations')
            ->where('player_id', $player->id)
            ->where('token_hash', $hash);

        if ($lock) {
            $query->lockForUpdate();
        }

        $invitation = $query->first();

        abort_unless($invitation !== null, 404);

        abort_if(
            $invitation->consumed_at !== null
            || now()->greaterThanOrEqualTo(
                CarbonImmutable::parse($invitation->expires_at)
            )
            || ! $player->is_active
            || $player->created_by === null,
            410
        );

        return [$player, $invitation];
    }

    public function show(
        Request $request,
        string $token
    ): Response {
        [$player, $invitation] = $this->invitation($token);
        UiPalette::useOwnerPalette($player->created_by);

        $user = $request->user();

        $matchesEmail = $user !== null
            && Str::lower($user->email) === $invitation->email;

        $linkedElsewhere = $user !== null
            && $user->profile_player_id !== null
            && (int) $user->profile_player_id !== $player->id;

        $occupied = User::query()
            ->where('profile_player_id', $player->id)
            ->when(
                $user !== null,
                fn ($query) => $query->where('id', '<>', $user->id)
            )
            ->exists();

        return Inertia::render('join/show', [
            'invitation' => [
                'player_name' => $player->name,
                'player_color' => $player->color,
                'share_statistics' => (bool) $invitation->share_statistics,
                'expires_at' => $invitation->expires_at,
                'email_hint' => self::maskEmail((string) $invitation->email),
            ],
            'account' => $user ? [
                'name' => $user->name,
                'matches_email' => $matchesEmail,
                'verified' => $user->hasVerifiedEmail(),
                'linked_elsewhere' => $linkedElsewhere,
            ] : null,
            'available' => ! $occupied,
            // Con la cuenta lista puede activar los avisos de su jugador en este móvil.
            'push' => $matchesEmail && $user->hasVerifiedEmail() && ! $occupied
                && GuestPushSender::enabled()
                    ? [
                        'public_key' => GuestPushSender::publicKey(),
                        'url' => route('players.account.push', $token),
                    ]
                    : null,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'urls' => [
                'register' => route(
                    'players.account.register',
                    $token
                ),
                'login' => route(
                    'players.account.login',
                    $token
                ),
                'verify' => route(
                    'players.account.verify',
                    $token
                ),
                'accept' => route(
                    'players.account.accept',
                    $token
                ),
            ],
        ]);
    }

    public function push(Request $request, string $token): JsonResponse
    {
        abort_unless(GuestPushSender::enabled(), 404);

        [$player, $invitation] = $this->invitation($token);
        $user = $request->user();

        abort_unless(
            Str::lower($user->email) === $invitation->email
                && $user->hasVerifiedEmail()
                && ! User::query()
                    ->where('profile_player_id', $player->id)
                    ->where('id', '<>', $user->id)
                    ->exists(),
            403
        );

        $device = PushSubscriptionRegistrar::store($request, $player->id, PushSubscriptionRegistrar::validate($request));
        PlayerAlertsController::sendWelcome($player, $device);

        return response()->json(['subscribed' => true]);
    }

    public function login(
        Request $request,
        string $token
    ): RedirectResponse {
        $this->invitation($token);

        $url = route('players.account.join', $token);

        if ($request->user()) {
            return redirect()->to($url);
        }

        $request->session()->put('url.intended', $url);

        return redirect()->route('login');
    }

    public function verify(
        Request $request,
        string $token
    ): RedirectResponse {
        [$player, $invitation] = $this->invitation($token);

        $user = $request->user();

        abort_unless(
            $user
            && Str::lower($user->email) === $invitation->email,
            403
        );

        $url = route('players.account.join', $token);

        if ($user->hasVerifiedEmail()) {
            return redirect()->to($url);
        }

        $request->session()->put('url.intended', $url);

        return redirect()->route('verification.notice');
    }

    public function register(
        Request $request,
        string $token,
        CreateNewUser $creator
    ): RedirectResponse {
        // Una sesión existente debe usar la vinculación normal.
        abort_if($request->user() !== null, 403);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'password_confirmation' => ['required', 'string'],
            'ui_palette' => ['required', 'in:original,calm-blue'],
        ]);

        $email = Str::lower(trim($validated['email']));

        $user = DB::transaction(function () use (
            $token,
            $validated,
            $email,
            $creator
        ) {
            [$player, $invitation] =
                $this->invitation($token, true);

            if ($email !== $invitation->email) {
                throw ValidationException::withMessages([
                    'email' => 'Usa el correo al que está destinada esta invitación.',
                ]);
            }

            abort_if(
                User::query()
                    ->where('profile_player_id', $player->id)
                    ->exists(),
                409
            );

            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Ya tienes una cuenta. Inicia sesión para continuar.',
                ]);
            }

            return $creator->create([
                ...$validated,
                'email' => $email,
            ]);
        }, 3);

        // Recordada: en el móvil nadie espera tener que volver a entrar.
        Auth::login($user, remember: true);

        $request->session()->regenerate();

        $request->session()->put(
            'url.intended',
            route('players.account.join', $token)
        );

        try {
            event(new Registered($user));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()
                ->route('players.account.join', $token)
                ->with(
                    'error',
                    'Cuenta creada. Reenvía el correo de verificación para continuar.'
                );
        }

        return redirect()
            ->route('players.account.join', $token)
            ->with(
                'success',
                'Cuenta creada. Comprueba tu correo electrónico.'
            );
    }

    /** «a•••@example.com»: pista del correo con el que registrarse. */
    private static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
