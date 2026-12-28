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
use App\Support\PlayScores;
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

        // Un reintento de una partida manual ya guardada vuelve adonde habría
        // vuelto el primer envío (la sesión o el origen), sin duplicar y con
        // los datos de la partida guardada, no los del reintento.
        if ($result['outcome'] === RecordPlays::DUPLICATE) {
            return $this->manualRegistrationRedirect($request, $gameIds, $playerIds, $meetup)
                ->with('success', 'Esta partida ya estaba registrada. No se ha duplicado.');
        }

        if ($result['outcome'] === RecordPlays::ALREADY_REGISTERED) {
            return PlayReturn::pollAlreadyRegisteredRedirect($request, (int) $pollId);
        }

        if ($pollId) {
            return PlayReturn::pollRegistrationRedirect($request, $pollId)->with(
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

                // Puntuaciones opcionales: por jugador o del equipo. Sin el
                // campo se conservan las guardadas si no cambia el juego.
                'scores' => ['sometimes', 'array'],
                'scores.*' => PlayScores::rules(),
                'team_score' => ['sometimes', ...PlayScores::rules()],
                // Modalidad con la que se abrió el formulario (equipo o
                // individual), para detectar si ha cambiado mientras tanto.
                'team_mode' => ['sometimes', 'boolean'],

                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

                // Sin el campo, la partida conserva su sesión.
                'meetup_id' => ['sometimes', 'nullable', 'integer'],
            ], [
                'play_version.required' => 'Actualiza la partida antes de guardar.',
                ...PlayScores::messages(['scores.*', 'team_score']),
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

        DB::transaction(function () use ($play) {
            // Mismo orden de bloqueos que al editar (UpdatePlay): primero la
            // partida y después sus participantes. Borrar antes los
            // participantes cruzaba los bloqueos con una edición simultánea
            // y MySQL abortaba una de las dos con un interbloqueo.
            $current = Play::query()->whereKey($play->id)->lockForUpdate()->first();

            // Otra pestaña ya la borró: no queda nada que hacer.
            if ($current === null) {
                return;
            }

            $current->players()->detach();
            $current->delete();
        });

        return redirect()
            ->route('plays.index')
            ->with(
                'success',
                'Partida eliminada correctamente.'
            );
    }
}
