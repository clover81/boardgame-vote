<?php

namespace App\Http\Controllers;

use App\Actions\Games\CreateGame;
use App\Actions\Games\DeleteGame;
use App\Actions\Games\UpdateGame;
use App\Http\Requests\Games\StoreGameRequest;
use App\Models\Game;
use App\Models\GameCollection;
use App\Services\GameCollectionMembershipService;
use App\Support\GameAccess;
use App\Support\GameEditPage;
use App\Support\GameFormRules;
use App\Support\GameIndexPage;
use App\Support\GameReturn;
use App\Support\GameShowPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    public function index(Request $request): Response
    {
        return GameIndexPage::render($request);
    }

    public function show(Request $request, Game $game): Response
    {
        return GameShowPage::render($request, $game);
    }

    public function edit(Request $request, Game $game): Response
    {
        return GameEditPage::render($request, $game);
    }

    public function create(Request $request): Response
    {
        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    $request->user()->id
                )
                ->orderByDesc(
                    'is_default'
                )
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                    'is_default',
                ]);

        /*
     * Al crear un juego dejamos marcada
     * automáticamente la colección principal.
     */
        $defaultCollectionIds =
            $collections
                ->where(
                    'is_default',
                    true
                )
                ->pluck('id')
                ->values();

        /*
     * Por seguridad, si por algún motivo
     * no hay principal usamos la primera.
     */
        if (
            $defaultCollectionIds->isEmpty() &&
            $collections->isNotEmpty()
        ) {
            $defaultCollectionIds =
                collect([
                    $collections
                        ->first()
                        ->id,
                ]);
        }

        $selectedCollection = $collections->firstWhere('id', $request->integer('collection_id'));
        if ($selectedCollection !== null) {
            $defaultCollectionIds = collect([$selectedCollection->id]);
        }

        return Inertia::render(
            'games/create',
            [
                'collections' => $collections,

                'default_collection_ids' => $defaultCollectionIds,
                'discovery_bgg_id' => $request->user()->canEditSharedCatalog() && $request->integer('discovery_bgg_id') > 0
                    && DB::table('bgg_discovery_games')->where('bgg_id', $request->integer('discovery_bgg_id'))->exists()
                        ? $request->integer('discovery_bgg_id')
                        : null,
            ]
        );
    }

    public function store(StoreGameRequest $request, CreateGame $createGame): RedirectResponse
    {
        $validated = $request->validated();
        $userId = (int) $request->user()->id;

        $ownedCollectionIds = $this->ownedCollectionIds($userId, $validated);
        if ($ownedCollectionIds === null) {
            return back()->withErrors([
                'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
            ])->withInput();
        }

        ['game' => $game, 'outcome' => $outcome] = $createGame->handle(
            $userId,
            $validated,
            $ownedCollectionIds,
            $request->boolean('first_collection'),
        );

        $returnFilters = GameReturn::listFilters($request);

        if ($outcome === CreateGame::CREATED) {
            return redirect()
                ->route('games.index', $returnFilters)
                ->with('success', 'Juego añadido correctamente.');
        }

        $showQuery = $returnFilters === []
            ? []
            : ['back' => route('games.index', $returnFilters, false)];

        return redirect()
            ->route('games.show', ['game' => $game, ...$showQuery])
            ->with('success', $outcome === CreateGame::EXISTING
                ? 'El juego ya estaba importado desde BGG y se ha añadido a tu colección.'
                : 'El juego que ya tenías se ha vinculado con BoardGameGeek.');
    }

    public function update(Request $request, Game $game): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        GameAccess::authorize($userId, $game);

        $globalFieldsReadOnly = ! $request->user()->canEditSharedCatalog()
            && GameCollectionMembershipService::hasForeignGameReferences($game, $userId);

        // Los formularios de Inertia deben identificar la versión que se abrió.
        // Se mantienen las solicitudes anteriores sin metadatos de edición.
        $snapshot = [];
        if ($request->headers->has('X-Inertia') || $request->hasAny(['edit_version', 'original_collection_ids'])) {
            $snapshot = $request->validate([
                'edit_version' => ['required', 'string'],
                'original_collection_ids' => ['required', 'array'],
                'original_collection_ids.*' => ['integer', 'distinct'],
                'collection_ids' => ['present', 'array'],
            ], [
                'edit_version.required' => 'Actualiza la página antes de guardar esta ficha.',
            ]);

            if (($snapshot['edit_version'] === 'collections') !== $globalFieldsReadOnly) {
                throw ValidationException::withMessages([
                    'edit_version' => 'Han cambiado los permisos de la ficha. Recarga la página antes de guardar.',
                ]);
            }
        }

        $validated = $request->validate($globalFieldsReadOnly
            ? [
                'collection_ids' => ['nullable', 'array'],
                'collection_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:game_collections,id',
                ],
            ]
            : [
                ...GameFormRules::catalog($request->filled('min_playtime')),
                'collection_ids' => [
                    'nullable',
                    'array',
                ],
                'collection_ids.*' => [
                    'integer',
                    'distinct',
                    'exists:game_collections,id',
                ],
            ]);

        $ownedCollectionIds = $this->ownedCollectionIds($userId, $validated);
        if ($ownedCollectionIds === null) {
            return back()->withErrors([
                'collection_ids' => 'Alguna colección seleccionada no te pertenece.',
            ])->withInput();
        }

        $idealPlayerCounts = $validated['ideal_player_counts'] ?? [];

        unset($validated['ideal_player_counts'], $validated['collection_ids']);

        app(UpdateGame::class)->handle(
            $request->user(),
            $game,
            $validated,
            $idealPlayerCounts,
            $ownedCollectionIds,
            $globalFieldsReadOnly,
            $snapshot,
        );

        // Editado desde su ficha: se vuelve a ella, con el origen que tenía,
        // si el juego sigue en alguna colección (si no, al destino de siempre).
        if ($request->query('desde') === 'ficha' && GameAccess::userHasGame($userId, (int) $game->id)) {
            return redirect()
                ->route('games.show', ['game' => $game, ...GameReturn::showQuery($request, $game)])
                ->with('success', $globalFieldsReadOnly
                    ? 'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
                    : 'Juego actualizado correctamente.');
        }

        $returnUrl = GameReturn::pollUrl($request, $game);

        if ($returnUrl === null) {
            $playerId = GameReturn::playerId($request);
            if ($playerId !== null) {
                $returnUrl = route('players.show', $playerId);
            }
        }

        if ($returnUrl !== null) {
            return redirect()->to($returnUrl)->with(
                'success',
                $globalFieldsReadOnly
                    ? 'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
                    : 'Juego actualizado correctamente.'
            );
        }

        $returnRoute = match ($request->query('from')) {
            'history' => 'plays.index',
            'statistics' => 'statistics.index',
            default => null,
        };

        if ($returnRoute !== null) {
            return redirect()->route($returnRoute)->with(
                'success',
                $globalFieldsReadOnly
                    ? 'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
                    : 'Juego actualizado correctamente.'
            );
        }

        $filters = GameReturn::listFilters($request);

        if ($globalFieldsReadOnly) {
            return redirect()->route('games.index', $filters)->with(
                'success',
                'Se han actualizado tus colecciones. La ficha compartida no se ha modificado.'
            );
        }

        return redirect()
            ->route('games.index', $filters)
            ->with('success', 'Juego actualizado correctamente.');
    }

    public function detachCollection(
        Request $request,
        Game $game,
        GameCollection $collection
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        abort_unless($collection->created_by === $userId, 403);

        $removed = DB::transaction(function () use ($game, $collection, $userId) {
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);
            $current = GameCollection::query()->where('created_by', $userId)
                ->lockForUpdate()->findOrFail($collection->id);

            if (GameCollectionMembershipService::busy($current)) {
                return false;
            }

            abort_unless($lockedGame->collections()->detach($current->id) === 1, 404);

            return true;
        });

        if (! $removed) {
            return back()->withErrors(['collection_ids' => GameCollectionMembershipService::BUSY])
                ->with('error', GameCollectionMembershipService::BUSY);
        }

        if (GameAccess::userHasGame($userId, (int) $game->id)) {
            return back()->with('success', 'Juego eliminado de la colección.');
        }

        return redirect()
            ->route('games.index', GameReturn::listFilters($request))
            ->with('success', 'Juego eliminado de tu colección.');
    }

    public function destroy(
        Request $request,
        Game $game
    ): RedirectResponse {
        $userId = (int) $request->user()->id;

        GameAccess::authorize($userId, $game);

        $blockedReason = app(DeleteGame::class)->handle($userId, $game);

        if ($blockedReason !== null) {
            return back()->withErrors(['game' => $blockedReason]);
        }

        return redirect()
            ->route('games.index', GameReturn::listFilters($request))
            ->with('success', 'Juego eliminado definitivamente.');
    }

    /**
     * Colecciones elegidas, si todas pertenecen al usuario.
     *
     * @param  array<string, mixed>  $validated
     * @return Collection<int, int>|null
     */
    private function ownedCollectionIds(int $userId, array $validated): ?Collection
    {
        $requestedCollectionIds = collect((array) ($validated['collection_ids'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $ownedCollectionIds = GameCollection::query()
            ->where('created_by', $userId)
            ->whereIn('id', $requestedCollectionIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        return $ownedCollectionIds->count() === $requestedCollectionIds->count()
            ? $ownedCollectionIds
            : null;
    }
}
