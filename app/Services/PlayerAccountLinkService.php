<?php

namespace App\Services;

use App\Models\Player;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlayerAccountLinkService
{
    /** @param  iterable<User>  $accounts */
    public static function panelVersion(Player $player, iterable $accounts, ?string $pendingHash): string
    {
        $links = [];
        foreach ($accounts as $account) {
            $links[] = [$account->id, $account->group_statistics_player_id];
        }

        // La página no necesita los identificadores de cuenta ni la huella de la invitación.
        return hash_hmac('sha256', json_encode([
            'player-account-panel', $player->id, $player->is_active, $links, $pendingHash,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function lockOwnedPlayer(
        User $owner,
        Player $player,
        ?string $expectedVersion
    ): Player {
        $locked = Player::query()
            ->whereKey($player->id)
            ->where('created_by', $owner->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($expectedVersion !== null) {
            $pendingHash = DB::table('player_account_invitations')
                ->where('player_id', $locked->id)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->value('token_hash');
            $accounts = $this->linkedAccounts($locked)->orderBy('id')
                ->lockForUpdate()->get(['id', 'group_statistics_player_id']);

            if (! hash_equals(self::panelVersion($locked, $accounts, $pendingHash), $expectedVersion)) {
                throw ValidationException::withMessages([
                    'account_version' => 'La cuenta, la invitación o los permisos han cambiado. Revisa la ficha antes de repetir la acción.',
                ]);
            }
        }

        return $locked;
    }

    /** @return Builder<User> */
    private function linkedAccounts(Player $player): Builder
    {
        return User::query()
            ->where('profile_player_id', $player->id);
    }

    public function invite(
        User $owner,
        Player $player,
        string $email,
        bool $shareStatistics,
        ?string $expectedVersion = null
    ): string {
        return DB::transaction(function () use (
            $owner,
            $player,
            $email,
            $shareStatistics,
            $expectedVersion
        ) {
            $locked = $this->lockOwnedPlayer($owner, $player, $expectedVersion);

            abort_unless($locked->is_active, 403);

            if ($this->linkedAccounts($locked)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Este jugador ya tiene una cuenta vinculada.',
                ]);
            }

            $email = Str::lower(trim($email));

            if ($email === Str::lower($owner->email)) {
                throw ValidationException::withMessages([
                    'email' => 'Introduce el correo de tu amigo, no el tuyo.',
                ]);
            }

            $token = bin2hex(random_bytes(32));

            DB::table('player_account_invitations')->updateOrInsert(
                ['player_id' => $locked->id],
                [
                    'email' => $email,
                    'token_hash' => hash('sha256', $token),
                    'share_statistics' => $shareStatistics,
                    'expires_at' => now()->addDays(7),
                    'consumed_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            return $token;
        }, 3);
    }

    public function accept(
        User $account,
        string $token
    ): Player {
        abort_unless(
            preg_match('/\A[a-f0-9]{64}\z/', $token) === 1,
            404
        );

        $hash = hash('sha256', $token);

        $initial = DB::table('player_account_invitations')
            ->where('token_hash', $hash)
            ->first();

        abort_unless($initial !== null, 404);

        return DB::transaction(function () use (
            $account,
            $initial,
            $hash
        ) {
            // Mismo orden de bloqueo que las operaciones del propietario.
            $player = Player::query()
                ->whereKey($initial->player_id)
                ->lockForUpdate()
                ->firstOrFail();

            $invitation = DB::table('player_account_invitations')
                ->where('player_id', $player->id)
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            abort_unless($invitation !== null, 404);

            abort_if(
                $invitation->consumed_at !== null
                || now()->greaterThanOrEqualTo(
                    CarbonImmutable::parse(
                        $invitation->expires_at
                    )
                ),
                410
            );

            $user = User::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $player->is_active
                && $player->created_by !== null
                && $player->created_by !== $user->id
                && $user->hasVerifiedEmail()
                && Str::lower($user->email) === $invitation->email,
                403
            );

            if (
                $user->profile_player_id !== null
                && (int) $user->profile_player_id !== $player->id
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'Tu cuenta ya representa a otro jugador.',
                ]);
            }

            if (
                $this->linkedAccounts($player)
                    ->where('id', '<>', $user->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'Este jugador ya está asociado a otra cuenta.',
                ]);
            }

            // Compartir «Me apetece jugar» se autoriza para cada
            // organizador: una vinculación nueva empieza sin compartir,
            // aunque quedara activado de una vinculación anterior.
            $isNewLink = (int) $user->profile_player_id !== $player->id;

            $user->forceFill([
                'profile_player_id' => $player->id,
                'group_statistics_player_id' => $invitation->share_statistics
                        ? $player->id
                        : null,
                ...($isNewLink ? ['share_wishlist' => false] : []),
            ])->save();

            DB::table('player_account_invitations')
                ->where('id', $invitation->id)
                ->update([
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

            return $player;
        }, 3);
    }

    public function updateAccess(
        User $owner,
        Player $player,
        bool $shareStatistics,
        ?string $expectedVersion = null
    ): void {
        DB::transaction(function () use (
            $owner,
            $player,
            $shareStatistics,
            $expectedVersion
        ) {
            $locked = $this->lockOwnedPlayer($owner, $player, $expectedVersion);

            $accounts = $this->linkedAccounts($locked)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $accounts->count() !== 1
                || $accounts->first()->id === $owner->id
            ) {
                throw ValidationException::withMessages([
                    'share_statistics' => 'No existe una vinculación única válida.',
                ]);
            }

            if ($shareStatistics && ! $locked->is_active) {
                throw ValidationException::withMessages([
                    'share_statistics' => 'Activa primero el jugador.',
                ]);
            }

            $accounts->first()->forceFill([
                'group_statistics_player_id' => $shareStatistics ? $locked->id : null,
            ])->save();

        }, 3);
    }

    public function revokeInvitation(
        User $owner,
        Player $player,
        ?string $expectedVersion = null
    ): void {
        DB::transaction(function () use ($owner, $player, $expectedVersion) {
            $locked = $this->lockOwnedPlayer($owner, $player, $expectedVersion);

            DB::table('player_account_invitations')
                ->where('player_id', $locked->id)
                ->whereNull('consumed_at')
                ->delete();
        }, 3);
    }

    public function unlink(
        User $owner,
        Player $player,
        ?string $expectedVersion = null
    ): void {
        DB::transaction(function () use ($owner, $player, $expectedVersion) {
            $locked = $this->lockOwnedPlayer($owner, $player, $expectedVersion);

            $accounts = $this->linkedAccounts($locked)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($accounts as $account) {
                // Sin vínculo no hay a quién compartir la lista: el permiso
                // se retira y habrá que darlo de nuevo si se vuelve a vincular.
                $account->forceFill([
                    'profile_player_id' => null,
                    'group_statistics_player_id' => null,
                    'share_wishlist' => false,
                ])->save();
            }

            DB::table('player_account_invitations')
                ->where('player_id', $locked->id)
                ->delete();

            // Se conservan el jugador, su historial y todas
            // las partidas, votaciones y colecciones existentes.
        }, 3);
    }
}
