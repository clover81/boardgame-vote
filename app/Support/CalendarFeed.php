<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\User;
use App\Services\GroupStatisticsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * «Mis sesiones en el calendario»: un enlace personal y secreto al que se
 * suscribe el calendario del móvil o Google Calendar. Lleva las sesiones que
 * organiza la cuenta y aquellas a las que han invitado a su jugador, salvo
 * las que ha rechazado. Las sesiones canceladas, en borrador o borradas
 * desaparecen solas del calendario en la siguiente actualización.
 */
final class CalendarFeed
{
    private const TIMEZONE = 'Europe/Madrid';

    // Lo ya pasado se conserva un tiempo; lo más antiguo deja de enviarse.
    private const PAST_DAYS = 90;

    private const LIMIT = 300;

    public static function url(User $user): ?string
    {
        return is_string($user->calendar_token) && $user->calendar_token !== ''
            ? route('calendar-feed.show', ['token' => $user->calendar_token])
            : null;
    }

    /** Crea el enlace o lo cambia por uno nuevo: el anterior deja de funcionar. */
    public static function rotate(User $user): void
    {
        $token = Str::random(40);

        $user->forceFill([
            'calendar_token' => $token,
            'calendar_token_hash' => hash('sha256', $token),
        ])->save();
    }

    public static function disable(User $user): void
    {
        $user->forceFill(['calendar_token' => null, 'calendar_token_hash' => null])->save();
    }

    public static function userFor(string $token): ?User
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        return User::query()->where('calendar_token_hash', hash('sha256', $token))->first();
    }

    public static function ics(User $user): string
    {
        $from = now(self::TIMEZONE)->subDays(self::PAST_DAYS)->toDateString();
        $events = [];

        Meetup::query()
            ->where('created_by', $user->id)
            ->whereIn('status', ['open', 'closed'])
            ->where('starts_on', '>=', $from)
            ->orderByDesc('starts_on')
            ->limit(self::LIMIT)
            ->get()
            ->each(function (Meetup $meetup) use (&$events) {
                $events[$meetup->id] = [$meetup, url('/meetups/'.$meetup->id)];
            });

        $player = app(GroupStatisticsService::class)->linkedPlayer($user);

        if ($player !== null) {
            Meetup::query()
                ->where('created_by', $player->created_by)
                ->whereIn('status', ['open', 'closed'])
                ->where('starts_on', '>=', $from)
                ->whereHas('invitations', fn (Builder $query) => $query->where('player_id', $player->id))
                ->with(['invitations' => fn ($query) => $query->where('player_id', $player->id)])
                ->orderByDesc('starts_on')
                ->limit(self::LIMIT)
                ->get()
                ->each(function (Meetup $meetup) use (&$events) {
                    /** @var MeetupInvitation $invitation */
                    $invitation = $meetup->invitations->first();

                    if (! isset($events[$meetup->id]) && ! self::declined($meetup, $invitation)) {
                        $events[$meetup->id] = [$meetup, url('/group/activity/'.$meetup->id.'/invitation')];
                    }
                });
        }

        return MeetupCalendar::feed(array_values($events), 'Clover · Sesiones de juegos');
    }

    /** Ha respondido que no a todo lo que incluye la sesión. */
    private static function declined(Meetup $meetup, MeetupInvitation $invitation): bool
    {
        if ($invitation->responded_at === null) {
            return false;
        }

        $answers = array_filter([
            $invitation->first_game,
            $meetup->has_second_game ? $invitation->second_game : null,
            $meetup->has_dinner ? $invitation->dinner : null,
        ], fn ($answer) => $answer !== null);

        return $answers !== [] && ! in_array('yes', $answers, true) && ! in_array('maybe', $answers, true);
    }
}
