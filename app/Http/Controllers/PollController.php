<?php

namespace App\Http\Controllers;

use App\Actions\Polls\CreatePoll;
use App\Actions\Polls\DeletePoll;
use App\Http\Requests\Polls\PollRecommendationsRequest;
use App\Http\Requests\Polls\StorePollRequest;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Poll;
use App\Support\MeetupPollSlots;
use App\Support\PollCreatePage;
use App\Support\PollGameRecommendations;
use App\Support\PollIndexPage;
use App\Support\PollReturn;
use App\Support\PollShowPage;
use App\Support\PollWishlistMatches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class PollController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTADO DE VOTACIONES
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): Response
    {
        return PollIndexPage::render($request->user(), $request);
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function create(Request $request): Response|RedirectResponse
    {
        $userId =
            $request->user()->id;

        $parentPoll = null;
        $parentPollId = $request->integer('parent_poll_id');

        $meetupSource = null;

        $sourceInput = $request->validate([
            'meetup_id' => [
                'nullable', 'required_with:meetup_slot',
                'integer', 'min:1',
            ],
            'meetup_slot' => [
                'nullable', 'required_with:meetup_id',
                'integer', 'in:1,2',
            ],
        ]);

        if (! empty($sourceInput['meetup_id'])) {
            $meetup = Meetup::query()
                ->whereKey($sourceInput['meetup_id'])
                ->where('created_by', $userId)
                ->firstOrFail();

            $slot = (int) $sourceInput['meetup_slot'];

            $existingPoll = MeetupPollSlots::poll($meetup, $slot)->first(['id', 'status']);

            if ($existingPoll !== null) {
                if ($existingPoll->status === 'draft' && $request->query('propuestas') === '1') {
                    return redirect()->route('polls.show', [
                        'poll' => $existingPoll, 'from' => 'meetup', 'propuestas' => '1',
                    ])->withFragment('candidatos');
                }

                return redirect()->route('polls.show', $existingPoll);
            }

            $preparationError = MeetupPollSlots::preparationError($meetup, $slot);
            if ($preparationError !== null) {
                return redirect()->route('meetups.show', $meetup)
                    ->withFragment('preparar-juegos')
                    ->with('error', $preparationError);
            }

            $parentPollId = MeetupPollSlots::parent(
                $meetup,
                $slot
            )->id ?? 0;

            $meetupSource = PollCreatePage::meetupSource($meetup, $slot, $userId);
        }

        if ($parentPollId > 0) {
            $parentPoll = Poll::query()
                ->whereKey($parentPollId)
                ->where('created_by', $userId)
                ->firstOrFail();

            abort_if(
                $parentPoll->meetup_id !== null
                    && $meetupSource === null,
                403,
                'Prepara la segunda partida desde la sesión.'
            );

            abort_unless(
                $parentPoll->parent_poll_id === null
                && $parentPoll->tie_break_for_poll_id === null
                && $parentPoll->status === 'draft'
                && $parentPoll->secondGamePoll()->doesntExist(),
                409,
                'Esta sesión no admite una segunda votación nueva.'
            );
        }

        return PollCreatePage::render($userId, $request, $parentPoll, $meetupSource);
    }

    /*
    |--------------------------------------------------------------------------
    | GUARDAR NUEVA VOTACIÓN
    |--------------------------------------------------------------------------
    */

    public function store(StorePollRequest $request, CreatePoll $createPoll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validated();
        $prepareSecond = ! empty($validated['create_second_game']);
        $submissionKey = $validated['submission_key'] ?? null;

        // Reenvío del mismo formulario: se vuelve a la votación ya creada.
        $existing = $submissionKey === null ? null : Poll::query()
            ->where('created_by', $userId)
            ->where('submission_key', $submissionKey)
            ->first();

        if ($existing !== null) {
            return $this->redirectCreatedPoll($existing, $prepareSecond);
        }

        $poll = $createPoll->handle($userId, $validated);

        if ($poll instanceof RedirectResponse) {
            return $poll;
        }

        return $this->redirectCreatedPoll(
            $poll,
            ! isset($validated['parent_poll_id']) && $prepareSecond
        );
    }

    private function redirectCreatedPoll(
        Poll $poll,
        bool $prepareSecond
    ): RedirectResponse {
        if (
            $prepareSecond &&
            $poll->parent_poll_id === null &&
            $poll->status === 'draft' &&
            $poll->secondGamePoll()->doesntExist()
        ) {
            return redirect()
                ->route('polls.create', ['parent_poll_id' => $poll->id, ...PollReturn::query(request()->query('back'))])
                ->with(
                    'success',
                    'Primera partida preparada. Prepara ahora la votación de la segunda.'
                );
        }

        return redirect()
            ->route(
                'polls.show',
                PollReturn::show($poll)
            )
            ->with(
                'success',
                'Votación creada correctamente.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | VER VOTACIÓN EN ADMINISTRACIÓN
    |--------------------------------------------------------------------------
    */

    public function show(Request $request, Poll $poll): Response
    {
        return PollShowPage::render($poll, $request->user());
    }

    /**
     * Borra una votación propia. Con «redo», vuelve a la sesión para
     * prepararla de nuevo; si no, al listado con los mismos filtros.
     */
    public function destroy(Request $request, Poll $poll, DeletePoll $deletePoll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $redoMeetupId = $request->boolean('redo') ? $poll->meetup_id : null;

        abort_unless((int) $poll->created_by === $userId, 403);

        $blockedReason = $deletePoll->handle($userId, $poll, $request->input('confirmation'));

        if ($blockedReason !== null) {
            return back()->with('error', $blockedReason);
        }

        if ($redoMeetupId !== null) {
            return redirect()
                ->to(route('meetups.show', ['meetup' => $redoMeetupId, 'focus' => 'preparar-juegos']).'#preparar-juegos')
                ->with('success', 'Votación borrada. Prepárala de nuevo cuando quieras.');
        }

        $filters = collect($request->query())
            ->only(['search', 'collection_id', 'status'])
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->all();

        return redirect()
            ->route('polls.index', $filters)
            ->with('success', 'Votación eliminada definitivamente.');
    }

    public function recommendations(PollRecommendationsRequest $request): JsonResponse
    {
        [$collectionIds, $playerIds] = $this->recommendationScope($request);

        return response()->json([
            'recommendations' => PollGameRecommendations::for((int) $request->user()->id, $collectionIds, $playerIds),
        ]);
    }

    /**
     * Cuántos de los participantes elegidos tienen cada juego en su lista
     * «Me apetece jugar» compartida. Solo números: nunca quién.
     */
    public function wishlistMatches(PollRecommendationsRequest $request): JsonResponse
    {
        [$collectionIds, $playerIds] = $this->recommendationScope($request);

        return response()->json(
            PollWishlistMatches::for((int) $request->user()->id, $collectionIds, $playerIds),
        );
    }

    /**
     * Colecciones y jugadores de la petición, validados como propios.
     *
     * @return array{0: Collection<int, int>, 1: Collection<int, int>}
     */
    private function recommendationScope(PollRecommendationsRequest $request): array
    {
        $validated = $request->validated();
        $userId = (int) $request->user()->id;

        // Solo colecciones propias; si falta alguna, la petición no es válida.
        $collectionIds = GameCollection::query()
            ->where('created_by', $userId)
            ->whereIn('id', $validated['collection_ids'])
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);

        if ($collectionIds->count() !== count($validated['collection_ids'])) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Una de las colecciones seleccionadas no es válida.',
            ]);
        }

        $playerIds = collect((array) $validated['player_ids'])
            ->map(fn ($id): int => (int) $id)
            ->values();

        return [$collectionIds, $playerIds];
    }
}
