<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;

final class MeetupPersonalLink
{
    public static function credential(Meetup $meetup, MeetupInvitation $guest): string
    {
        abort_unless($guest->meetup_id === (int) $meetup->id, 404);

        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new \RuntimeException('Application key not configured.');
        }

        // Domain separation: never reuse this MAC for another feature.
        // The legacy hash doubles as a rotation nonce, not as the secret key.
        return hash_hmac('sha256', implode(':', [
            'clover-meetup-personal-v1',
            $meetup->public_token,
            $meetup->id,
            $guest->id,
            $guest->response_token_hash ?? '',
        ]), $key);
    }

    public static function matches(Meetup $meetup, MeetupInvitation $guest, string $credential): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $credential) === 1
            && hash_equals(self::credential($meetup, $guest), $credential);
    }

    public static function url(Meetup $meetup, MeetupInvitation $guest): string
    {
        return route('meetups.public.guest', [
            'token' => $meetup->public_token,
            'invitation' => $guest->id,
            'credential' => self::credential($meetup, $guest),
        ]);
    }

    public static function shortUrl(Meetup $meetup, MeetupInvitation $guest): string
    {
        return route('meetups.public.guest.short', [
            'invitation' => $guest->id,
            'code' => self::shortCode($meetup, $guest),
        ]);
    }

    /** Manifiesto para instalar la app con este enlace como punto de arranque. */
    public static function appManifestPath(Meetup $meetup, MeetupInvitation $guest): string
    {
        return route('app.guest.manifest', [
            'invitation' => $guest->id,
            'code' => self::shortCode($meetup, $guest),
        ], false);
    }

    /** @return array{Meetup, MeetupInvitation} */
    public static function findByShortCode(int $invitation, string $code): array
    {
        $guest = MeetupInvitation::query()->with('meetup')->findOrFail($invitation);
        $meetup = $guest->meetup;

        abort_unless($meetup !== null && $meetup->status !== 'draft'
            && hash_equals(self::shortCode($meetup, $guest), $code), 404);

        return [$meetup, $guest];
    }

    private static function shortCode(Meetup $meetup, MeetupInvitation $guest): string
    {
        $credential = hex2bin(self::credential($meetup, $guest));
        if ($credential === false) {
            throw new \LogicException('Expected a hexadecimal meetup credential.');
        }

        return rtrim(strtr(base64_encode($credential), '+/', '-_'), '=');
    }

    /** @return array{Meetup, MeetupInvitation} */
    public static function find(string $token, int $invitation, string $credential, bool $sharedLock = false): array
    {
        $meetup = Meetup::query()->where('public_token', $token)
            ->where('status', '!=', 'draft')
            ->when($sharedLock, fn ($query) => $query->sharedLock())
            ->firstOrFail();
        $guest = $meetup->invitations()->whereKey($invitation)
            ->when($sharedLock, fn ($query) => $query->sharedLock())
            ->firstOrFail();
        abort_unless(self::matches($meetup, $guest, $credential), 404);

        return [$meetup, $guest];
    }
}
