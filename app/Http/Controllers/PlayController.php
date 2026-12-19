<?php

namespace App\Http\Controllers;

use App\Actions\Plays\RecordPlays;
use App\Actions\Plays\UpdatePlay;
use App\Http\Requests\Plays\StorePlayRequest;
use App\Models\Play;
use App\Models\Poll;
use App\Support\PlayCreatePage;
use App\Support\PlayEditPage;
use App\Support\PlayFromPollPage;
use App\Support\PlayIndexPage;
use App\Support\PlayReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class PlayController extends Controller
{
    public function index(Request $request): Response
    {
        return PlayIndexPage::render($request);
    }

    public function create(Request $request): Response
    {
        return PlayCreatePage::render($request);
    }

    public function createFromPoll(Request $request, Poll $poll): Response|RedirectResponse
    {
        return PlayFromPollPage::render($request, $poll);
    }

    public function store(StorePlayRequest $request, RecordPlays $recordPlays): RedirectResponse
    {
        $result = $recordPlays->handle((int) $request->user()->id, $request->validated());
        $gameIds = $result['game_ids'];
        $playerIds = $result['player_ids'];
        $pollId = $result['poll_id'];
        $meetup = $result['meetup'];

        if ($result['outcome'] === RecordPlays::DUPLICATE) {
            return redirect()
                ->route('plays.index')
                ->with('success', 'Esta partida ya estaba registrada. No se ha duplicado.');
        }

        if ($result['outcome'] === RecordPlays::ALREADY_REGISTERED) {
            return redirect()
                ->route('polls.show', [$pollId, ...PlayReturn::pollQuery($request)])
                ->withErrors([
                    'play' => 'Las partidas de esta votación ya han sido registradas.',
                ]);
        }

        if ($pollId) {
            $meetupReturnUrl = PlayReturn::meetupRegistrationUrl($request, $pollId);
            $redirect = $meetupReturnUrl !== null
                ? redirect()->to($meetupReturnUrl)
                : redirect()->route('polls.show', [$pollId, ...PlayReturn::pollQuery($request)]);

            return $redirect->with(
                'success',
                $gameIds->count() > 1
                    ? 'Partidas registradas correctamente.'
                    : 'Partida registrada correctamente.'
            );
        }

        // Si la partida se registra desde la ficha del juego,
        // regresar a ella conservando los filtros originales.
        // Nunca aceptar destinos externos ni fichas de otros juegos.
        $back = $request->query('back');

        $gamePath = $gameIds->count() === 1
            ? route('games.show', $gameIds->first(), false)
            : null;

        $returnsToPlayer = is_string($back) && str_starts_with($back, '/players/')
            && $playerIds->contains(fn (int $id): bool => $back === route('players.show', $id, false));

        if ($back === '/plays' || $returnsToPlayer || (
            is_string($back) &&
            $gamePath !== null &&
            ($back === $gamePath || str_starts_with($back, $gamePath.'?'))
        )) {
            return redirect()->to($back)->with(
                'success',
                'Partida registrada correctamente.'
            );
        }

        // Sin otro destino pedido, de vuelta a la quedada de la partida.
        if ($meetup !== null) {
            return redirect()
                ->route('meetups.show', $meetup)
                ->with('success', 'Partida registrada en la quedada.');
        }

        return redirect()
            ->route(
                'games.index'
            )
            ->with(
                'success',
                'Partida registrada correctamente.'
            );
    }

    public function edit(Request $request, Play $play): Response
    {
        return PlayEditPage::render($request, $play);
    }

    public function update(
        Request $request,
        Play $play
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        abort_unless(
            $play->created_by ===
                $userId,
            403
        );

        $validated =
            $request->validate([
                'play_version' => [
                    $request->headers->has('X-Inertia') ? 'required' : 'sometimes',
                    'string',
                    'size:64',
                ],
                'game_id' => [
                    'required',
                    'integer',
                    'exists:games,id',
                ],

                'expansion_id' => [
                    'nullable',
                    'integer',
                    'exists:expansions,id',
                ],

                'played_at' => [
                    'required',
                    'date',
                ],

                'player_ids' => [
                    'required',
                    'array',
                    'min:1',
                ],

                'player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'team_result' => ['sometimes', 'nullable', 'in:won,lost'],
                'winner_player_ids' => ['sometimes', 'array'],
                'winner_player_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:players,id',
                ],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

                // Sin el campo, la partida conserva su quedada.
                'meetup_id' => ['sometimes', 'nullable', 'integer'],
            ], [
                'play_version.required' => 'Actualiza la partida antes de guardar.',
            ]);

        // La vuelta a la ficha del juego se decide con el juego de antes.
        $gameReturn = PlayReturn::editGame($request, $play);

        app(UpdatePlay::class)->handle($userId, $play, $validated);

        $pollReturn = PlayReturn::editPoll($request, $play);

        return redirect()
            ->to($pollReturn['url'] ?? $gameReturn ?? route('plays.index'))
            ->with('success', 'Partida actualizada correctamente.');
    }

    public function destroy(
        Request $request,
        Play $play
    ): RedirectResponse {
        abort_unless(
            $play->created_by ===
                $request->user()->id,
            403
        );

        DB::transaction(
            function () use ($play) {
                $play
                    ->players()
                    ->detach();

                $play->delete();
            }
        );

        return redirect()
            ->route('plays.index')
            ->with(
                'success',
                'Partida eliminada correctamente.'
            );
    }
}
