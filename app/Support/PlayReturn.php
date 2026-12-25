<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Play;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Destinos de vuelta al registrar o editar una partida.
 */
final class PlayReturn
{
    /** @return array{back?: string} */
    public static function pollQuery(Request $request): array
    {
        return PollReturn::query($request->query('back'));
    }

    /**
     * ¿La partida a mano pide volver a un origen válido? Inicio, Grupo,
     * Partidas, uno de los jugadores de la partida o la ficha de su juego
     * (con sus filtros). Nunca destinos externos ni fichas de otros juegos.
     *
     * @param  Collection<int, int>  $gameIds
     * @param  Collection<int, int>  $playerIds
     */
    public static function hasManualOrigin(Request $request, Collection $gameIds, Collection $playerIds): bool
    {
        $back = $request->query('back');
        if (! is_string($back)) {
            return false;
        }

        if (in_array($back, ['/plays', '/dashboard', '/group'], true)) {
            return true;
        }

        if (str_starts_with($back, '/players/')) {
            return $playerIds->contains(fn (int $id): bool => $back === route('players.show', $id, false));
        }

        $gamePath = $gameIds->count() === 1 ? route('games.show', $gameIds->first(), false) : null;

        return $gamePath !== null && ($back === $gamePath || str_starts_with($back, $gamePath.'?'));
    }

    public static function meetupRegistrationUrl(Request $request, int $pollId): ?string
    {
        if ($request->query('from') !== 'meetup') {
            return null;
        }

        $meetupId = Meetup::query()
            ->where('created_by', $request->user()->id)
            ->whereHas('polls', fn ($query) => $query->whereKey($pollId))
            ->value('id');

        return $meetupId !== null
            ? route('meetups.show', ['meetup' => $meetupId, 'focus' => 'preparar-juegos'], false).'#preparar-juegos'
            : null;
    }

    /** @return array{url: string, back: string|null, from?: string}|null */
    public static function editPoll(Request $request, Play $play): ?array
    {
        $origin = $request->query('from');
        if (! in_array($origin, ['poll', 'meetup'], true)) {
            return null;
        }

        $poll = $play->poll()
            ->where('created_by', $request->user()->id)
            ->first(['id', 'meetup_id']);
        if ($poll === null) {
            return null;
        }

        if ($origin === 'meetup' && $poll->meetup_id !== null) {
            return [
                'url' => route('polls.show', ['poll' => $poll, 'from' => 'meetup']),
                'back' => null,
                'from' => 'meetup',
            ];
        }

        if ($request->query('back') === '/plays') {
            return [
                'url' => route('polls.show', [$play->poll_id, 'from' => 'history']),
                'back' => '/plays',
            ];
        }

        $query = PlayReturn::pollQuery($request);

        return [
            'url' => route('polls.show', [$play->poll_id, ...$query]),
            'back' => $query['back'] ?? null,
        ];
    }

    public static function editGame(Request $request, Play $play): ?string
    {
        $back = $request->query('back');
        $path = route('games.show', $play->game_id, false);

        if (! is_string($back) || ($back !== $path && ! str_starts_with($back, $path.'?'))) {
            return null;
        }

        $isOwned = $play->game()->whereHas('collections', fn ($query) => $query
            ->where('game_collections.created_by', $request->user()->id))->exists();

        return $isOwned ? $back : null;
    }
}
