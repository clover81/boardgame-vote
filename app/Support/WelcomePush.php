<?php

namespace App\Support;

use App\Jobs\SendDevicePush;
use App\Models\MeetupInvitation;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\DB;

/**
 * Primer aviso al móvil que se acaba de activar, para que vea que le llegan.
 * Si ya tiene algo pendiente (confirmar o votar) se lo recuerda con el
 * enlace directo: lo que pasó antes de activarlos no le llegó.
 */
class WelcomePush
{
    /**
     * @param  list<int>  $playerIds  Jugadores que son esta persona.
     * @param  string  $body  Texto de bienvenida si no tiene nada pendiente.
     */
    public static function send(?PushSubscription $device, array $playerIds, string $body, string $url): void
    {
        if ($device === null) {
            return;
        }

        $payload = self::pendingPayload($playerIds) ?? [
            'title' => 'Avisos activados',
            'body' => $body,
            'url' => $url,
            'tag' => 'clover-avisos',
        ];

        $push = new SendDevicePush((int) $device->id, $payload);

        DB::afterCommit(fn () => rescue(fn () => dispatch($push)));
    }

    /**
     * @param  list<int>  $playerIds
     * @return array{title: string, body: string, url: string, tag: string, icon?: string}|null
     */
    public static function pendingPayload(array $playerIds): ?array
    {
        $guest = collect($playerIds)
            ->unique()
            ->map(fn (int $id) => PlayerInvitations::pending($id))
            ->filter()
            ->sortBy(fn (MeetupInvitation $guest) => [$guest->meetup->starts_on->toDateString(), $guest->meetup->id])
            ->first();

        if ($guest === null) {
            return null;
        }

        $meetup = $guest->meetup;
        $attendance = $guest->responded_at === null && $meetup->acceptsResponses();

        return [
            'title' => 'Tienes pendiente: '.$meetup->name,
            'body' => $attendance
                ? '¿Vienes? Confirma tu asistencia.'
                : 'La votación está abierta: elige a qué jugar.',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, $attendance ? 'attendance' : 'voting'),
            'tag' => 'clover-avisos',
        ];
    }
}
