<?php

namespace App\Http\Controllers;

use App\Actions\Plays\RecordPlays;
use App\Actions\Plays\UpdatePlay;
use App\Http\Requests\Plays\StorePlayRequest;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Support\PlayCreatePage;
use App\Support\PlayEditPage;
use App\Support\PlayFromPollPage;
use App\Support\PlayIndexPage;
use App\Support\PlayReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        // Un reintento de algo ya guardado vuelve adonde habría vuelto el
        // primer envío (la votación, la sesión o el origen), sin duplicar.
        if ($result['outcome'] === RecordPlays::DUPLICATE) {
            $validated = $request->validated();
            $pollId = isset($validated['poll_id']) ? (int) $validated['poll_id'] : null;
            $redirect = $pollId
                ? $this->pollRegistrationRedirect($request, $pollId)
                : $this->manualRegistrationRedirect(
                    $request,
                    collect((array) ($validated['game_ids'] ?? []))->map(fn ($id) => (int) $id)->unique()->values(),
                    collect((array) ($validated['player_ids'] ?? []))->map(fn ($id) => (int) $id),
                    $meetup,
                );

            return $redirect->with('success', 'Esta partida ya estaba registrada. No se ha duplicado.');
        }

        if ($result['outcome'] === RecordPlays::ALREADY_REGISTERED) {
            return redirect()
                ->route('polls.show', [$pollId, ...PlayReturn::pollQuery($request)])
                ->withErrors([
                    'play' => 'Las partidas de esta votación ya han sido registradas.',
                ]);
        }

        if ($pollId) {
            return $this->pollRegistrationRedirect($request, $pollId)->with(
                'success',
                $gameIds->count() > 1
                    ? 'Partidas registradas correctamente.'
                    : 'Partida registrada correctamente.'
            );
        }

        return $this->manualRegistrationRedirect($request, $gameIds, $playerIds, $meetup)->with(
            'success',
            $meetup !== null && ! PlayReturn::hasManualOrigin($request, $gameIds, $playerIds)
                ? 'Partida registrada en la sesión.'
                : 'Partida registrada correctamente.'
        );
    }

    /**
     * Guardar vuelve adonde lleva «Volver»: Inicio, la sesión o la
     * votación con su origen.
     */
    private function pollRegistrationRedirect(Request $request, int $pollId): RedirectResponse
    {
        if ($request->query('from') === 'dashboard') {
            return redirect()->route('dashboard');
        }

        $meetupReturnUrl = PlayReturn::meetupRegistrationUrl($request, $pollId);

        return $meetupReturnUrl !== null
            ? redirect()->to($meetupReturnUrl)
            : redirect()->route('polls.show', [$pollId, ...PlayReturn::pollQuery($request)]);
    }

    /**
     * Partida a mano: al origen pedido si es válido (Inicio, Grupo,
     * Partidas, uno de sus jugadores o la ficha de su juego); si no, a su
     * sesión; y si no tiene, a Partidas, donde se ve la nueva.
     *
     * @param  Collection<int, int>  $gameIds
     * @param  Collection<int, int>  $playerIds
     */
    private function manualRegistrationRedirect(
        Request $request,
        Collection $gameIds,
        Collection $playerIds,
        ?Meetup $meetup,
    ): RedirectResponse {
        if (PlayReturn::hasManualOrigin($request, $gameIds, $playerIds)) {
            return redirect()->to((string) $request->query('back'));
        }

        return $meetup !== null
            ? redirect()->route('meetups.show', $meetup)
            : redirect()->route('plays.index');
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

                // Sin el campo, la partida conserva su sesión.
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
