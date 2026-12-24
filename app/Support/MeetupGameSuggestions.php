<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MeetupGameSuggestions
{
    /** Turno ficticio de la lista única de quien va a las dos partidas. */
    public const BOTH = 0;

    /**
     * @param  list<1|2>  $eligibleSlots
     * @param  list<1|2>  $openSlots
     */
    public static function proposesForBoth(array $eligibleSlots, array $openSlots): bool
    {
        return count($eligibleSlots) === 2 && count($openSlots) === 2;
    }

    /** @return Builder<Game> */
    public static function games(Meetup $meetup): Builder
    {
        return Game::query()->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.created_by', $meetup->created_by)
                ->where('game_collections.is_public', true));
    }

    /** @return list<1|2> */
    public static function eligibleSlots(Meetup $meetup, MeetupInvitation $guest): array
    {
        if (! $guest->hasResponded() || $meetup->status === 'cancelled') {
            return [];
        }

        $answers = [1 => $guest->first_game];
        if ($meetup->has_second_game) {
            $answers[2] = $guest->second_game;
        }

        return array_keys(array_filter($answers, fn ($answer) => in_array($answer, ['yes', 'maybe'], true)));
    }

    /**
     * @param  list<1|2>  $eligibleSlots
     * @return list<1|2>
     */
    public static function openSlots(Meetup $meetup, array $eligibleSlots, bool $lockPolls = false): array
    {
        if ($eligibleSlots === [] || ! $meetup->acceptsResponses()) {
            return [];
        }

        $started = $meetup->polls()->where('created_by', $meetup->created_by)
            ->whereIn('meetup_slot', $eligibleSlots)
            ->when($lockPolls, fn ($query) => $query->lockForUpdate())
            ->get(['meetup_slot', 'status'])
            ->whereIn('status', ['open', 'closed'])
            ->pluck('meetup_slot')->all();

        return array_values(array_diff($eligibleSlots, $started));
    }

    /**
     * Lo que proponen quienes van (o quizá) a una partida. Los invitados no
     * suelen afinar por partida: un juego propuesto en cualquiera de las dos
     * cuenta en todas las partidas a las que va quien lo propone.
     *
     * @return array<int, list<string>>
     */
    public static function forOrganizer(Meetup $meetup, int $slot): array
    {
        /** @var Collection<int, object{game_id: int, display_name: string}> $rows */
        $rows = self::attendeeProposals($meetup, $slot)
            ->orderBy('guest.display_name')
            ->get(['suggestion.game_id', 'guest.display_name']);

        return $rows->groupBy(fn ($row) => $row->game_id)
            ->map(fn ($guests) => array_values($guests->map(fn ($guest) => $guest->display_name)->unique()->all()))
            ->all();
    }

    /**
     * Cuántos invitados proponen cada juego en un turno, sin nombres: es lo
     * que ven los invitados. Cuenta solo a quien va (o quizá) a ese turno y
     * solo juegos que siguen en el catálogo de la sesión.
     *
     * @return array<int, int>
     */
    public static function proposalCounts(Meetup $meetup, int $slot): array
    {
        return self::organizerProposals($meetup)
            // En la lista única cuenta cada invitado una vez, proponga en una partida o en las dos.
            ->when($slot !== self::BOTH, fn ($query) => $query->where('suggestion.meetup_slot', $slot))
            ->groupBy('suggestion.game_id')
            ->selectRaw('suggestion.game_id as game_id, count(distinct guest.id) as total')
            ->pluck('total', 'game_id')
            ->mapWithKeys(fn ($total, $gameId) => [(int) $gameId => (int) $total])
            ->all();
    }

    /** @return array<1|2, list<array{id: int, name: string, proposers: list<string>}>> */
    public static function overview(Meetup $meetup): array
    {
        $slots = $meetup->has_second_game ? [1, 2] : [1];
        $overview = [];
        foreach ($slots as $slot) {
            /** @var Collection<int, object{game_id: int, name: string, display_name: string}> $rows */
            $rows = self::attendeeProposals($meetup, $slot)
                ->join('games', 'games.id', '=', 'suggestion.game_id')
                ->orderBy('games.name')
                ->orderBy('games.id')
                ->orderBy('guest.display_name')
                ->get(['suggestion.game_id', 'games.name', 'guest.display_name']);

            if ($rows->isEmpty()) {
                continue;
            }

            $overview[$slot] = array_values($rows->groupBy(fn ($row) => $row->game_id)->map(fn ($proposals) => [
                'id' => (int) $proposals->first()->game_id,
                'name' => $proposals->first()->name,
                'proposers' => array_values($proposals->map(fn ($proposal) => $proposal->display_name)->unique()->all()),
            ])->all());
        }

        return $overview;
    }

    /** Propuestas de cualquier partida hechas por quien va (o quizá) a esta. */
    private static function attendeeProposals(Meetup $meetup, int $slot): QueryBuilder
    {
        return DB::table('meetup_game_suggestions as suggestion')
            ->join('meetup_invitations as guest', 'guest.id', '=', 'suggestion.meetup_invitation_id')
            ->where('guest.meetup_id', $meetup->id)
            ->whereIn('suggestion.game_id', self::games($meetup)->select('games.id'))
            ->whereNotNull('guest.responded_at')
            ->whereIn($slot === 2 ? 'guest.second_game' : 'guest.first_game', ['yes', 'maybe'])
            // Sin segunda partida, las propuestas que quedaran de ella no cuentan.
            ->when(! $meetup->has_second_game, fn ($query) => $query
                ->where('suggestion.meetup_slot', 1)
                ->when($slot === 2, fn ($none) => $none->whereRaw('1 = 0')));
    }

    private static function organizerProposals(Meetup $meetup): QueryBuilder
    {
        return DB::table('meetup_game_suggestions as suggestion')
            ->join('meetup_invitations as guest', 'guest.id', '=', 'suggestion.meetup_invitation_id')
            ->where('guest.meetup_id', $meetup->id)
            ->whereIn('suggestion.game_id', self::games($meetup)->select('games.id'))
            ->whereNotNull('guest.responded_at')
            ->where(function (QueryBuilder $query) use ($meetup) {
                $query->where(fn (QueryBuilder $turn) => $turn
                    ->where('suggestion.meetup_slot', 1)
                    ->whereIn('guest.first_game', ['yes', 'maybe']));

                if ($meetup->has_second_game) {
                    $query->orWhere(fn (QueryBuilder $turn) => $turn
                        ->where('suggestion.meetup_slot', 2)
                        ->whereIn('guest.second_game', ['yes', 'maybe']));
                }
            });
    }
}
