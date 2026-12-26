<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Player;
use App\Models\Poll;
use Illuminate\Http\Request;

/**
 * Destinos de vuelta desde la ficha de un juego: una votación, un jugador
 * o el listado con los filtros que tenía.
 */
final class GameReturn
{
    public static function pollUrl(Request $request, Game $game): ?string
    {
        $return = $request->query('poll_return');

        if (! is_string($return) ||
            ! preg_match('~^/polls/([1-9][0-9]*)(?:\\?([^#]*))?$~D', $return, $matches)) {
            return null;
        }

        $pollId = (int) $matches[1];

        $poll = Poll::query()
            ->whereKey($pollId)
            ->where('created_by', $request->user()->id)
            ->where(function ($query) use ($game) {
                $query->whereHas('candidates',
                    fn ($candidate) => $candidate->where('game_id', $game->id))
                    ->orWhereHas('plays',
                        fn ($play) => $play->where('game_id', $game->id));
            })
            ->first(['id', 'meetup_id']);

        if ($poll === null) {
            return null;
        }

        parse_str($matches[2] ?? '', $input);
        $params = ['poll' => $poll];

        $origin = $input['from'] ?? null;
        if ($origin === 'history' || ($origin === 'meetup' && $poll->meetup_id !== null)) {
            $params['from'] = $origin;
        }

        $params += PollReturn::query($input['back'] ?? null);

        return route('polls.show', $params);
    }

    public static function playerId(Request $request): ?int
    {
        $playerId = filter_var($request->query('player_return'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($playerId === false) {
            return null;
        }

        return Player::query()->whereKey($playerId)->where('created_by', $request->user()->id)->exists()
            ? $playerId
            : null;
    }

    /**
     * Origen con el que se vuelve a abrir la ficha de un juego (tras
     * editarla desde ella): solo destinos que la propia ficha acepta.
     *
     * @return array<string, string|int>
     */
    public static function showQuery(Request $request, Game $game): array
    {
        if (self::pollUrl($request, $game) !== null) {
            return ['poll_return' => (string) $request->query('poll_return')];
        }

        $playerId = self::playerId($request);
        if ($playerId !== null) {
            return ['player_return' => $playerId];
        }

        $from = $request->query('from');
        if (in_array($from, ['history', 'statistics', 'dashboard'], true)) {
            return ['from' => $from];
        }

        $filters = self::listFilters($request);

        return $filters === [] ? [] : ['back' => route('games.index', $filters, false)];
    }

    /** @return array<string, string> */
    public static function listFilters(Request $request): array
    {
        $filters = [];
        $back = $request->query('back');
        if (is_string($back) && str_starts_with($back, '/games?')) {
            parse_str(substr($back, strlen('/games?')), $query);
            foreach (['collection_id', 'q', 'players', 'mode', 'duration', 'difficulty', 'sort', 'played'] as $key) {
                if (isset($query[$key]) && is_string($query[$key])) {
                    $filters[$key] = $query[$key];
                }
            }
        }

        return $filters;
    }
}
