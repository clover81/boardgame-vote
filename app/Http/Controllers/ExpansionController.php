<?php

namespace App\Http\Controllers;

use App\Models\Expansion;
use App\Models\Game;
use App\Services\GameCollectionMembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpansionController extends Controller
{
    public function store(Request $request, Game $game): RedirectResponse
    {
        $this->authorizeGame($request, $game);
        $this->authorizeUnsharedMutation($request, $game);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('expansions', 'name')
                    ->where('game_id', $game->id),
            ],
            'image_url' => ['nullable', 'url', 'max:255'],
            'bgg_url' => ['nullable', 'url', 'max:255'],
            'youtube_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $game, $validated) {
            // El juego puede haberse compartido o retirado durante la validación.
            $base = Game::query()->lockForUpdate()->findOrFail($game->id);
            $this->authorizeGame($request, $base);
            $this->authorizeUnsharedMutation($request, $base);

            // La relación fija game_id. Solo la importación asigna bgg_id.
            $base->expansions()->create([
                ...$validated,
                'is_active' => true,
            ]);
        }, 3);

        return back()->with('success', 'Expansión añadida.');
    }

    public function update(
        Request $request,
        Game $game,
        Expansion $expansion
    ): RedirectResponse {
        $this->authorizeGame($request, $game);

        abort_unless(
            $expansion->game_id === $game->id,
            404
        );

        $this->authorizeUnsharedMutation($request, $game, $expansion);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('expansions', 'name')
                    ->where('game_id', $game->id)
                    ->ignore($expansion->id),
            ],

            'image_url' => [
                'nullable',
                'url',
                'max:255',
            ],

            'bgg_url' => [
                'nullable',
                'url',
                'max:255',
            ],

            'youtube_url' => [
                'nullable',
                'url',
                'max:255',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'is_active' => [
                'boolean',
            ],
        ]);

        DB::transaction(function () use ($request, $game, $expansion, $validated) {
            $base = Game::query()->lockForUpdate()->findOrFail($game->id);
            $current = $base->expansions()->lockForUpdate()->findOrFail($expansion->id);
            $this->authorizeGame($request, $base);
            $this->authorizeUnsharedMutation($request, $base, $current);

            $url = $validated['bgg_url'] ?? null;
            if ($current->bgg_id !== null && $url !== null && $url !== $current->bgg_url
                && ! Expansion::matchesBggUrl($url, $current->bgg_id)) {
                throw ValidationException::withMessages([
                    'bgg_url' => 'El enlace no corresponde a esta expansión de BGG. Corrígelo o deja el campo vacío.',
                ]);
            }

            $current->update($validated);
        }, 3);

        return back()->with(
            'success',
            'Expansión actualizada.'
        );
    }

    public const HAS_PLAYS = 'No se ha eliminado la expansión: tiene partidas registradas. '
        .'Desactívala en «Editar» para que no se ofrezca en partidas nuevas; su historial y sus puntuaciones se conservan.';

    public function destroy(
        Request $request,
        Game $game,
        Expansion $expansion
    ): RedirectResponse {
        $this->authorizeGame($request, $game);

        abort_unless(
            $expansion->game_id === $game->id,
            404
        );

        // Las expansiones son globales. No podemos borrar referencias de otras cuentas.
        // La comprobación y la eliminación se hacen dentro de una sola transacción.
        $blockedReason = DB::transaction(function () use ($request, $game, $expansion): ?string {
            $game = Game::query()->lockForUpdate()->findOrFail($game->id);
            $current = Expansion::query()->lockForUpdate()->findOrFail($expansion->id);
            $this->authorizeGame($request, $game);
            $userId = (int) $request->user()->id;

            $sharedGame = DB::table('game_collection_game as gcg')
                ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                ->where('gcg.game_id', $game->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();

            $sharedExpansion = DB::table('game_collection_expansion as gce')
                ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
                ->where('gce.expansion_id', $current->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();

            if ($sharedGame || $sharedExpansion) {
                return 'No se ha eliminado la expansión: otra cuenta la utiliza en su colección.';
            }

            $foreignPlays = DB::table('plays')
                ->where('expansion_id', $current->id)
                ->where(function ($query) use ($userId) {
                    $query->where('created_by', '<>', $userId)
                        ->orWhereNull('created_by');
                })
                ->exists();

            $foreignPolls = DB::table('poll_candidates as pc')
                ->join('polls as p', 'p.id', '=', 'pc.poll_id')
                ->where('pc.expansion_id', $current->id)
                ->where(function ($query) use ($userId) {
                    $query->where('p.created_by', '<>', $userId)
                        ->orWhereNull('p.created_by');
                })
                ->exists();

            if ($foreignPlays || $foreignPolls) {
                return 'No se ha eliminado la expansión: figura en partidas o votaciones de otra cuenta.';
            }

            if (GameCollectionMembershipService::hasForeignGameReferences($game, $userId)) {
                return 'No se ha eliminado la expansión: otra cuenta utiliza la ficha de este juego.';
            }

            if (GameCollectionMembershipService::blocksDeletion($game, $current->id)) {
                return GameCollectionMembershipService::BUSY;
            }

            // Con partidas registradas no se borra: pasarlas al juego base
            // mezclaría su historial y sus puntuaciones con las del juego
            // base. Desactivarla la retira de las partidas nuevas.
            if (DB::table('plays')->where('expansion_id', $current->id)->exists()) {
                return self::HAS_PLAYS;
            }

            DB::table('poll_candidates')
                ->where('expansion_id', $current->id)
                ->update(['expansion_id' => null]);

            $current->delete();

            return null;
        });

        if ($blockedReason !== null) {
            // Flash global: visible desde la ficha y desde la página de edición.
            return back()->with('error', $blockedReason);
        }

        return back()->with('success', 'Expansión eliminada.');
    }

    private function authorizeUnsharedMutation(
        Request $request,
        Game $game,
        ?Expansion $expansion = null
    ): void {
        if ($request->user()->canEditSharedCatalog()) {
            return;
        }

        $userId = (int) $request->user()->id;

        $sharedGame = GameCollectionMembershipService::hasForeignGameReferences($game, $userId);

        // Proteger también expansiones asociadas a colecciones ajenas.
        $sharedExpansion = $expansion !== null
            && DB::table('game_collection_expansion as gce')
                ->join('game_collections as gc', 'gc.id', '=', 'gce.game_collection_id')
                ->where('gce.expansion_id', $expansion->id)
                ->where('gc.created_by', '<>', $userId)
                ->exists();

        // El historial de otras cuentas también utiliza datos globales.
        $foreignPlays = $expansion !== null
            && DB::table('plays')
                ->where('expansion_id', $expansion->id)
                ->where(function ($query) use ($userId) {
                    $query->where('created_by', '<>', $userId)
                        ->orWhereNull('created_by');
                })
                ->exists();

        $foreignPolls = $expansion !== null
            && DB::table('poll_candidates as pc')
                ->join('polls as p', 'p.id', '=', 'pc.poll_id')
                ->where('pc.expansion_id', $expansion->id)
                ->where(function ($query) use ($userId) {
                    $query->where('p.created_by', '<>', $userId)
                        ->orWhereNull('p.created_by');
                })
                ->exists();

        abort_if(
            $sharedGame || $sharedExpansion || $foreignPlays || $foreignPolls,
            403,
            'No puedes modificar una expansión compartida con otra cuenta.'
        );
    }

    private function authorizeGame(
        Request $request,
        Game $game
    ): void {
        $belongsToUser = $game
            ->collections()
            ->where(
                'game_collections.created_by',
                $request->user()->id
            )
            ->exists();

        abort_unless(
            $belongsToUser,
            403
        );
    }
}
