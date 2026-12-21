<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\PushIcon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Envía una notificación a todos los móviles de un jugador o de una cuenta y
 * borra los permisos que el navegador ya no reconoce (app desinstalada,
 * permiso retirado...).
 */
class GuestPushSender
{
    /**
     * Servicios de notificaciones de los navegadores. Solo se envía a ellos:
     * la dirección la manda el navegador, y no debe poder apuntar a otro sitio.
     */
    public const ALLOWED_HOST_SUFFIXES = [
        'fcm.googleapis.com',
        'push.services.mozilla.com',
        'push.apple.com',
        'notify.windows.com',
    ];

    public static function enabled(): bool
    {
        return (bool) config('mail.guest_notifications')
            && filled(config('services.webpush.public_key'))
            && filled(config('services.webpush.private_key'));
    }

    public static function publicKey(): ?string
    {
        return self::enabled() ? (string) config('services.webpush.public_key') : null;
    }

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        foreach (self::ALLOWED_HOST_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Móviles de un jugador: los activados desde sus enlaces de invitado y
     * los de la cuenta que es ese jugador (la de un amigo ligada a él, o la
     * del propio organizador). Cada móvil es una sola fila.
     *
     * @return Builder<PushSubscription>
     */
    public static function forPlayer(int $playerId): Builder
    {
        return PushSubscription::query()->where(fn (Builder $query) => $query
            ->where('player_id', $playerId)
            ->orWhereIn('user_id', User::query()->select('id')
                ->where(fn (Builder $users) => $users->where('profile_player_id', $playerId)->orWhere('self_player_id', $playerId))));
    }

    /**
     * Jugadores de la lista que tienen algún móvil con notificaciones.
     *
     * @param  iterable<int|string|null>  $playerIds
     * @return list<int>
     */
    public static function playersWithDevices(iterable $playerIds): array
    {
        $ids = collect($playerIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return array_values(array_unique(array_map('intval', [
            ...PushSubscription::query()->whereIn('player_id', $ids)->pluck('player_id')->all(),
            ...User::query()->whereIn('profile_player_id', $ids)->whereHas('pushSubscriptions')->pluck('profile_player_id')->all(),
            ...User::query()->whereIn('self_player_id', $ids)->whereHas('pushSubscriptions')->pluck('self_player_id')->all(),
        ])));
    }

    /**
     * Móviles de una cuenta: los activados con ella y los del jugador que es
     * esa cuenta (el organizador que los activó desde su propio enlace de
     * invitado). Si la cuenta los desactivó en ese móvil, no se cuenta.
     *
     * @return Builder<PushSubscription>
     */
    public static function forUser(int $userId): Builder
    {
        $user = User::query()->find($userId, ['id', 'self_player_id', 'profile_player_id']);
        $playerIds = array_values(array_filter([$user?->self_player_id, $user?->profile_player_id]));

        return PushSubscription::query()->where(fn (Builder $query) => $query
            ->where('user_id', $userId)
            ->when($playerIds !== [], fn (Builder $query) => $query->orWhere(fn (Builder $own) => $own
                ->whereIn('player_id', $playerIds)
                ->where(fn (Builder $declined) => $declined->whereNull('account_declined_by')
                    ->orWhere('account_declined_by', '<>', $userId)))));
    }

    public static function userHasDevices(int $userId): bool
    {
        return self::enabled() && self::forUser($userId)->exists();
    }

    /**
     * @param  array{title: string, body: string, url: string, tag: string, icon?: string}  $payload
     * @return bool Si llegó al menos a un móvil.
     */
    public function send(int $playerId, array $payload): bool
    {
        // A cada jugador, su propio meeple.
        $payload['icon'] ??= PushIcon::forPlayer($playerId);

        return $this->deliver(self::forPlayer($playerId), $payload);
    }

    /**
     * @param  array{title: string, body: string, url: string, tag: string, icon?: string}  $payload
     * @return bool Si llegó al menos a un móvil.
     */
    public function sendToUser(int $userId, array $payload): bool
    {
        return $this->deliver(self::forUser($userId), $payload);
    }

    /**
     * A un único móvil, si sigue registrado.
     *
     * @param  array{title: string, body: string, url: string, tag: string, icon?: string}  $payload
     */
    public function sendToDevice(int $subscriptionId, array $payload): bool
    {
        $playerId = PushSubscription::query()->whereKey($subscriptionId)->value('player_id');
        if ($playerId !== null) {
            $payload['icon'] ??= PushIcon::forPlayer((int) $playerId);
        }

        return $this->deliver(PushSubscription::query()->whereKey($subscriptionId), $payload);
    }

    /**
     * @param  Builder<PushSubscription>  $query
     * @param  array{title: string, body: string, url: string, tag: string, icon?: string}  $payload
     */
    private function deliver(Builder $query, array $payload): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $subscriptions = $query->get();

        if ($subscriptions->isEmpty()) {
            return false;
        }

        try {
            $webPush = $this->client();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $message = self::message($payload);
        $delivered = false;

        foreach ($subscriptions as $subscription) {
            if ($this->deliverTo($webPush, $subscription, $message, $payload['tag']) === null) {
                $delivered = true;
            }
        }

        return $delivered;
    }

    /**
     * Notificación de prueba a un móvil concreto, para comprobar desde Ajustes
     * que llegan. Devuelve el motivo si no se ha podido entregar.
     */
    public function test(PushSubscription $subscription): ?string
    {
        if (! self::enabled()) {
            return 'Las notificaciones no están configuradas en el servidor.';
        }

        try {
            $webPush = $this->client();
        } catch (Throwable $exception) {
            report($exception);

            return 'La configuración de notificaciones del servidor no es válida.';
        }

        return $this->deliverTo($webPush, $subscription, self::message([
            'title' => 'Notificaciones de Clover activadas',
            'body' => 'Así te llegarán los avisos de tus sesiones.',
            'url' => route('dashboard'),
            'tag' => 'clover-test',
            'icon' => $subscription->player_id !== null ? PushIcon::forPlayer($subscription->player_id) : PushIcon::LOGO,
        ]), 'clover-test');
    }

    /** @param array{title: string, body: string, url: string, tag: string, icon?: string} $payload */
    private static function message(array $payload): string
    {
        return json_encode([
            ...$payload,
            // Imagen grande: el meeple de quien protagoniza el aviso o el logo.
            'icon' => $payload['icon'] ?? PushIcon::LOGO,
            // Silueta blanca para la barra de estado.
            'badge' => '/icons/badge-96.png',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Envía a un móvil. Devuelve null si llegó o el motivo si no. Si el
     * navegador ya no reconoce el permiso, se borra. Los fallos quedan en el
     * registro (con el servicio y el código, nunca la dirección del móvil).
     */
    private function deliverTo(WebPush $webPush, PushSubscription $subscription, string $message, string $tag): ?string
    {
        try {
            $report = $webPush->sendOneNotification(
                Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding,
                ]),
                $message,
                ['TTL' => 60 * 60 * 24, 'urgency' => 'normal', 'topic' => substr(md5($tag), 0, 32)],
            );
        } catch (Throwable $exception) {
            report($exception);

            return 'No se ha podido enviar a este móvil. Desactívalas y vuelve a activarlas.';
        }

        if ($report->isSuccess()) {
            $subscription->forceFill(['last_delivered_at' => now()])->save();

            return null;
        }

        $status = $report->getResponse()?->getStatusCode();

        Log::warning('Notificación push no entregada', [
            'service' => parse_url($subscription->endpoint, PHP_URL_HOST),
            'status' => $status,
            'reason' => mb_substr($report->getReason(), 0, 300),
            'expired' => $report->isSubscriptionExpired(),
        ]);

        if ($report->isSubscriptionExpired()) {
            $subscription->delete();

            return 'Este móvil ya no acepta notificaciones de Clover. Desactívalas y vuelve a activarlas.';
        }

        return match ($status) {
            403 => 'El servicio de notificaciones rechazó la clave del servidor (403). Desactívalas y vuelve a activarlas.',
            400, 413 => 'El servicio de notificaciones rechazó el aviso ('.$status.').',
            default => 'El servicio de notificaciones no lo aceptó'.($status ? ' ('.$status.')' : '').'.',
        };
    }

    protected function client(): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => (string) config('services.webpush.subject'),
                'publicKey' => (string) config('services.webpush.public_key'),
                'privateKey' => (string) config('services.webpush.private_key'),
            ],
        ], ['TTL' => 60 * 60 * 24], logger: Log::channel(config('logging.default')));
    }
}
