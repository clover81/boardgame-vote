<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Support\GameWishlist;
use App\Support\MeetupGameSuggestions;
use App\Support\MeetupPersonalLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Me apetece jugar» desde cada lugar en el que se ve un juego. La cuenta
 * sale siempre de la sesión; un enlace de invitado no identifica a nadie.
 * Añadir (PUT) y quitar (DELETE) son idempotentes.
 */
class GameWishlistController extends Controller
{
    public function catalogUpdate(Request $request, string $token, int $game): JsonResponse
    {
        return $this->save($request, $this->catalog($token), $game);
    }

    public function catalogDestroy(Request $request, string $token, int $game): JsonResponse
    {
        $this->catalog($token);

        return $this->forget($request, $game);
    }

    public function catalogImport(Request $request, string $token): JsonResponse
    {
        return $this->import($request, $this->catalog($token));
    }

    public function friendUpdate(Request $request, GameCollection $collection, int $game): JsonResponse
    {
        return $this->save($request, $this->friendCollection($request, $collection), $game);
    }

    public function friendDestroy(Request $request, GameCollection $collection, int $game): JsonResponse
    {
        $this->friendCollection($request, $collection);

        return $this->forget($request, $game);
    }

    public function friendImport(Request $request, GameCollection $collection): JsonResponse
    {
        return $this->import($request, $this->friendCollection($request, $collection));
    }

    public function meetupUpdate(Request $request, string $token, int $invitation, string $credential, int $game): JsonResponse
    {
        return $this->save($request, $this->meetup($token, $invitation, $credential), $game);
    }

    public function meetupDestroy(Request $request, string $token, int $invitation, string $credential, int $game): JsonResponse
    {
        $this->meetup($token, $invitation, $credential);

        return $this->forget($request, $game);
    }

    public function meetupImport(Request $request, string $token, int $invitation, string $credential): JsonResponse
    {
        return $this->import($request, $this->meetup($token, $invitation, $credential));
    }

    /** @return Builder<Game> */
    private function catalog(string $token): Builder
    {
        $owner = User::query()->where('catalog_share_token', $token)->firstOrFail(['id']);

        return GameWishlist::catalogGames($owner);
    }

    /** @return Builder<Game> */
    private function friendCollection(Request $request, GameCollection $collection): Builder
    {
        // Las mismas reglas que la consulta de colecciones de amigos.
        abort_unless(
            (int) $collection->created_by !== (int) $request->user()->id
            && (bool) $collection->is_public,
            404
        );

        return Game::query()->where('is_active', true)
            ->whereHas('collections', fn ($query) => $query
                ->where('game_collections.id', $collection->id));
    }

    /** @return Builder<Game> */
    private function meetup(string $token, int $invitation, string $credential): Builder
    {
        // Los mismos juegos que el invitado puede ver para proponer.
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        abort_if(MeetupGameSuggestions::eligibleSlots($meetup, $guest) === [], 404);

        return MeetupGameSuggestions::games($meetup);
    }

    /**
     * Una pestaña abierta con otra cuenta (o antes de cerrar sesión) no
     * puede cambiar la lista de la cuenta que tiene ahora la sesión. Se
     * comprueba después del acceso al contexto: lo ajeno siempre es 404.
     */
    private function ensureSameAccount(Request $request): void
    {
        abort_unless(hash_equals(
            (string) $request->user()->id,
            (string) $request->header(GameWishlist::ACCOUNT_HEADER, ''),
        ), 409, 'La sesión ha cambiado. Recarga la página.');
    }

    /** @param  Builder<Game>  $accessible */
    private function save(Request $request, Builder $accessible, int $game): JsonResponse
    {
        $this->ensureSameAccount($request);
        abort_unless(GameWishlist::add($request->user(), $accessible, $game), 404);

        return $this->saved(true);
    }

    private function forget(Request $request, int $game): JsonResponse
    {
        $this->ensureSameAccount($request);
        GameWishlist::remove($request->user(), $game);

        return $this->saved(false);
    }

    /** @param  Builder<Game>  $accessible */
    private function import(Request $request, Builder $accessible): JsonResponse
    {
        $this->ensureSameAccount($request);
        $validated = $request->validate([
            'game_ids' => ['required', 'array', 'list', 'max:'.GameWishlist::IMPORT_LIMIT],
            'game_ids.*' => ['integer', 'min:1'],
        ]);

        return response()->json(GameWishlist::import(
            $request->user(),
            $accessible,
            array_values(array_map('intval', $validated['game_ids'])),
        ))->header('Cache-Control', 'private, no-store');
    }

    private function saved(bool $saved): JsonResponse
    {
        return response()->json(['saved' => $saved, 'at' => GameWishlist::stamp()])
            ->header('Cache-Control', 'private, no-store');
    }
}
