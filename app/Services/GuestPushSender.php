<?php

namespace App\Services;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Envía una notificación a todos los móviles de un jugador y borra los
 * permisos que el navegador ya no reconoce (app desinstalada, permiso
 * retirado...).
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
     * @param  array{title: string, body: string, url: string, tag: string}  $payload
     * @return bool Si llegó al menos a un móvil.
     */
    public function send(int $playerId, array $payload): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $subscriptions = PushSubscription::query()->where('player_id', $playerId)->get();

        if ($subscriptions->isEmpty()) {
            return false;
        }

        try {
            $webPush = $this->client();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $message = json_encode([
            ...$payload,
            'icon' => '/icons/icon-192.png',
            'badge' => '/icons/icon-192.png',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $delivered = false;

        foreach ($subscriptions as $subscription) {
            try {
                $report = $webPush->sendOneNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->public_key,
                        'authToken' => $subscription->auth_token,
                        'contentEncoding' => $subscription->content_encoding,
                    ]),
                    $message,
                    ['TTL' => 60 * 60 * 24, 'urgency' => 'normal', 'topic' => substr(md5($payload['tag']), 0, 32)],
                );
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($report->isSuccess()) {
                $delivered = true;
                $subscription->forceFill(['last_delivered_at' => now()])->save();
            } elseif ($report->isSubscriptionExpired()) {
                $subscription->delete();
            }
        }

        return $delivered;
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
