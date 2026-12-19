<?php

namespace App\Http\Controllers;

use App\Actions\Collections\BggRemovalOutcome;
use App\Actions\Collections\ConfirmBggRemoval;
use App\Actions\Collections\DeleteCollection;
use App\Actions\Collections\MakeDefaultCollection;
use App\Actions\Collections\SetCollectionVisibility;
use App\Actions\Collections\StartBggSync;
use App\Http\Requests\Collections\StoreCollectionRequest;
use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use App\Services\BggSyncRecoveryService;
use App\Support\BggCollectionPreviewResponse;
use App\Support\CollectionIndexPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class GameCollectionController extends Controller
{
    public function __construct(
        private readonly MakeDefaultCollection $makeDefault,
        private readonly DeleteCollection $delete,
        private readonly SetCollectionVisibility $setVisibility,
    ) {}

    public function index(
        Request $request,
        BggSyncRecoveryService $recovery,
        BggRetryCooldown $cooldown
    ): Response {
        return CollectionIndexPage::render($request, $recovery, $cooldown);
    }

    public function store(StoreCollectionRequest $request): RedirectResponse
    {
        GameCollection::create([
            'created_by' => $request->user()->id,
            'name' => $request->validated('name'),
            'is_default' => false,
        ]);

        return back()->with('success', 'Colección creada correctamente.');
    }

    public function makeDefault(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        $this->makeDefault->handle($this->ownerId($request, $collection), $collection);

        return back()->with('success', 'Colección predeterminada actualizada.');
    }

    public function destroy(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        $error = $this->delete->handle($this->ownerId($request, $collection), $collection);

        if ($error !== null) {
            return back()->withErrors(['collection' => $error]);
        }

        return back()->with('success', 'Colección eliminada correctamente.');
    }

    public function togglePublic(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        // Solo el propietario puede compartir la colección.
        $ownerId = $this->ownerId($request, $collection);

        // Una pestaña antigua no indica qué opción eligió el propietario.
        if (! $request->has('is_public')) {
            return back()->withErrors([
                'collection' => 'No se ha cambiado la visibilidad. Actualiza la página y vuelve a elegir la opción.',
            ]);
        }

        $validated = $request->validate(['is_public' => ['required', 'boolean']]);
        $isPublic = (bool) $validated['is_public'];

        $this->setVisibility->handle($ownerId, $collection, $isPublic);

        // Sincronizar el usuario autenticado con el token persistido.
        $request->user()->refresh();

        return back()->with(
            'success',
            $isPublic
                ? 'Colección compartida correctamente.'
                : 'Colección marcada como privada.'
        );
    }

    public function bggPreview(
        Request $request,
        GameCollection $collection,
        BggCollectionService $bgg,
        BggRetryCooldown $cooldown
    ): JsonResponse {
        $this->ownerId($request, $collection);

        return BggCollectionPreviewResponse::make($collection, $bgg, $cooldown);
    }

    public function syncBgg(
        Request $request,
        GameCollection $collection,
        StartBggSync $startSync
    ): RedirectResponse {
        $error = $startSync->handle($this->ownerId($request, $collection), $collection);

        if ($error !== null) {
            return back()->withErrors(['bgg' => $error]);
        }

        return back()->with('success', 'Sincronización enviada a la cola.');
    }

    public function confirmBggRemoval(
        Request $request,
        GameCollection $collection,
        Game $game,
        ConfirmBggRemoval $removal
    ): RedirectResponse {
        $this->ownerId($request, $collection);

        return $this->removalResponse($removal->game($collection, $game));
    }

    public function confirmBggExpansionRemoval(
        Request $request,
        GameCollection $collection,
        Expansion $expansion,
        ConfirmBggRemoval $removal
    ): RedirectResponse {
        $this->ownerId($request, $collection);

        return $this->removalResponse($removal->expansion($collection, $expansion));
    }

    // Solo el propietario puede consultar o modificar su colección.
    private function ownerId(Request $request, GameCollection $collection): int
    {
        $ownerId = (int) $request->user()->id;

        abort_unless((int) $collection->created_by === $ownerId, 403);

        return $ownerId;
    }

    private function removalResponse(BggRemovalOutcome $outcome): RedirectResponse
    {
        return $outcome->removed
            ? back()->with('success', $outcome->message)
            : back()->withErrors(['bgg' => $outcome->message]);
    }
}
