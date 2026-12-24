<?php

namespace App\Http\Controllers;

use App\Services\BggDiscoveryIndex;
use App\Services\BggService;
use App\Support\DiscoveryCoverage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class BggDiscoveryController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'tab' => ['nullable', Rule::in(['discover', 'saved'])],
            'q' => ['nullable', 'string', 'max:100'],
            'players' => ['nullable', 'integer', 'between:0,20'],
            'fit' => ['nullable', Rule::in(['ideal', 'recommended', 'allowed'])],
            'min_votes' => ['nullable', 'integer', Rule::in([0, 10, 20, 50, 100])],
            'rating' => ['nullable', 'numeric', 'between:0,10'],
            'duration' => ['nullable', 'integer', 'between:0,1440'],
            'difficulty' => ['nullable', Rule::in(['', 'light', 'medium', 'heavy'])],
            'category' => ['nullable', 'string', 'max:100'],
            'mechanism' => ['nullable', 'string', 'max:100'],
            'from_year' => ['nullable', 'integer', 'between:0,3000'],
            'exclude_owned' => ['nullable', 'boolean'],
            'exclude_shared' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['fit', 'rank', 'rating', 'newest', 'priority'])],
        ]);

        $saved = ($validated['tab'] ?? 'discover') === 'saved';
        $players = (int) ($validated['players'] ?? ($saved ? 0 : 7));
        $fit = $validated['fit'] ?? 'ideal';
        $minVotes = (int) ($validated['min_votes'] ?? 20);
        $excludeOwned = $request->boolean('exclude_owned', ! $saved);
        $excludeShared = $request->boolean('exclude_shared');
        $sort = $validated['sort'] ?? ($saved ? 'priority' : 'fit');
        $userId = (int) $request->user()->id;

        $owned = DB::table('game_collection_game as membership')
            ->join('game_collections as collection', 'collection.id', '=', 'membership.game_collection_id')
            ->join('games as game', 'game.id', '=', 'membership.game_id')
            ->where('collection.created_by', $userId)
            ->whereNotNull('game.bgg_id');

        // Mismo alcance que la pantalla de colecciones de amigos: únicamente
        // colecciones públicas y juegos activos. No se consultan listas privadas.
        $shared = DB::table('game_collection_game as membership')
            ->join('game_collections as collection', 'collection.id', '=', 'membership.game_collection_id')
            ->join('games as game', 'game.id', '=', 'membership.game_id')
            ->where('collection.created_by', '!=', $userId)
            ->where('collection.is_public', true)
            ->where('game.is_active', true)
            ->whereNotNull('game.bgg_id');

        $query = DB::table('bgg_discovery_games as discovery')
            ->leftJoin('bgg_discovery_votes as votes', function ($join) use ($players) {
                $join->on('votes.bgg_id', '=', 'discovery.bgg_id')->where('votes.players', $players);
            })
            ->leftJoin('bgg_purchase_candidates as purchase', function ($join) use ($userId) {
                $join->on('purchase.bgg_id', '=', 'discovery.bgg_id')->where('purchase.user_id', $userId);
            })
            ->select('discovery.*', 'votes.best_votes', 'votes.recommended_votes', 'votes.not_recommended_votes', 'purchase.priority', 'purchase.notes', 'purchase.target_price')
            ->selectSub((clone $owned)->whereColumn('game.bgg_id', 'discovery.bgg_id')->selectRaw('1')->limit(1), 'owned')
            ->selectSub((clone $shared)->whereColumn('game.bgg_id', 'discovery.bgg_id')->selectRaw('1')->limit(1), 'shared');

        if ($saved) {
            $query->whereNotNull('purchase.user_id');
        }
        if ($excludeOwned) {
            $query->whereNotIn('discovery.bgg_id', (clone $owned)->select('game.bgg_id'));
        }

        if ($excludeShared) {
            $query->whereNotIn('discovery.bgg_id', (clone $shared)->select('game.bgg_id'));
        }

        $totalVotes = '(votes.best_votes + votes.recommended_votes + votes.not_recommended_votes)';
        if ($players > 0) {
            $query->where('discovery.min_players', '<=', $players)->where('discovery.max_players', '>=', $players);
            if ($fit !== 'allowed') {
                $query->whereRaw($totalVotes.' >= ?', [max(1, $minVotes)]);
                if ($fit === 'ideal') {
                    $query->whereColumn('votes.best_votes', '>', 'votes.recommended_votes')
                        ->whereColumn('votes.best_votes', '>', 'votes.not_recommended_votes');
                } else {
                    $query->whereRaw('votes.best_votes + votes.recommended_votes > votes.not_recommended_votes');
                }
            }
        }

        $filters = [
            'tab' => $saved ? 'saved' : 'discover',
            'q' => trim((string) ($validated['q'] ?? '')),
            'players' => $players,
            'fit' => $fit,
            'min_votes' => $minVotes,
            'rating' => (float) ($validated['rating'] ?? 0),
            'duration' => (int) ($validated['duration'] ?? 0),
            'difficulty' => $validated['difficulty'] ?? '',
            'category' => trim((string) ($validated['category'] ?? '')),
            'mechanism' => trim((string) ($validated['mechanism'] ?? '')),
            'from_year' => (int) ($validated['from_year'] ?? 0),
            'exclude_owned' => $excludeOwned,
            'exclude_shared' => $excludeShared,
            'sort' => $sort,
        ];

        foreach (['q' => 'name', 'category' => 'categories', 'mechanism' => 'mechanisms'] as $filter => $column) {
            if ($filters[$filter] !== '') {
                $query->where('discovery.'.$column, 'like', '%'.$filters[$filter].'%');
            }
        }
        if ($filters['rating'] > 0) {
            $query->where('discovery.rating', '>=', $filters['rating']);
        }
        if ($filters['duration'] > 0) {
            $query->where('discovery.max_playtime', '<=', $filters['duration']);
        }
        if ($filters['from_year'] > 0) {
            $query->where('discovery.year', '>=', $filters['from_year']);
        }
        match ($filters['difficulty']) {
            'light' => $query->where('discovery.complexity', '<=', 2),
            'medium' => $query->where('discovery.complexity', '>', 2)->where('discovery.complexity', '<=', 3),
            'heavy' => $query->where('discovery.complexity', '>', 3),
            default => null,
        };

        // Clasificación propia: peso de los votos Best y Recommended, con
        // veinte votos de incertidumbre para que las muestras mínimas no dominen.
        if ($sort === 'fit' && $players > 0) {
            $query->orderByRaw('CASE WHEN votes.best_votes IS NULL THEN 1 ELSE 0 END')
                ->orderByRaw('(2.0 * votes.best_votes + votes.recommended_votes) / ('.$totalVotes.' + 20) DESC');
        } elseif ($sort === 'rating') {
            $query->orderByDesc('discovery.rating')->orderByDesc('discovery.ratings_count');
        } elseif ($sort === 'newest') {
            $query->orderByDesc('discovery.year');
        } elseif ($sort === 'priority') {
            $query->orderByRaw('CASE WHEN purchase.priority IS NULL THEN 1 ELSE 0 END')->orderBy('purchase.priority');
        }

        $games = $query->orderByRaw('CASE WHEN discovery.rank IS NULL THEN 1 ELSE 0 END')
            ->orderBy('discovery.rank')->orderBy('discovery.bgg_id')->paginate(24)->withQueryString();

        return Inertia::render('discovery/index', [
            'games' => $games,
            'filters' => $filters,
            'coverage' => fn () => DiscoveryCoverage::forUser($userId),
            'progress' => [
                'total' => DB::table('bgg_discovery_games')->count(),
                'ready' => DB::table('bgg_discovery_games')->whereNotNull('details_at')->count(),
                'saved' => DB::table('bgg_purchase_candidates')->where('user_id', $userId)->count(),
            ],
        ]);
    }

    public function import(Request $request, BggDiscoveryIndex $index): RedirectResponse
    {
        $request->validate(['catalogue' => ['required', 'file', 'max:65536']], [
            // PHP rechaza la subida antes de llegar aquí si supera su propio límite.
            'catalogue.uploaded' => 'El archivo no se ha podido subir: puede que supere el límite del servidor ('
                .ini_get('upload_max_filesize').'). Prueba con el ZIP oficial, que ocupa menos que el CSV.',
        ]);
        $file = $request->file('catalogue');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $count = $index->import($file->getPathname(), strtolower($file->getClientOriginalExtension()));
        } catch (LockTimeoutException) {
            return back()->withErrors(['catalogue' => 'El índice se está actualizando. Inténtalo de nuevo en unos segundos.']);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['catalogue' => $exception->getMessage()]);
        }

        return $this->returnToExplorer($request)->with('success', "Índice importado: {$count} juegos. Clover completará sus fichas en segundo plano.");
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        try {
            $results = app(BggService::class)->search($validated['q']);
        } catch (RuntimeException|ConnectionException $exception) {
            report($exception);

            return response()->json(['message' => 'BGG no está disponible en este momento.'], 502);
        }

        return response()->json(['results' => $results]);
    }

    public function add(Request $request, BggDiscoveryIndex $index): RedirectResponse
    {
        $validated = $request->validate(['bgg_id' => ['required', 'integer', 'between:1,2147483647']]);

        try {
            $added = $index->add(app(BggService::class), (int) $validated['bgg_id']);
        } catch (RuntimeException|ConnectionException|LockTimeoutException $exception) {
            report($exception);

            return back()->withErrors(['bgg_id' => 'No se ha podido consultar BGG. Vuelve a intentarlo más tarde.']);
        }

        if (! $added) {
            return back()->withErrors(['bgg_id' => 'BGG no ha devuelto un juego base para ese identificador.']);
        }

        $game = DB::table('bgg_discovery_games')->where('bgg_id', $validated['bgg_id'])->first();

        return redirect()->route('discovery.index', ['players' => 0, 'q' => mb_substr((string) $game?->name, 0, 100), 'exclude_owned' => 0])
            ->with('success', 'Juego añadido al explorador.');
    }

    public function save(Request $request, int $bggId): RedirectResponse
    {
        abort_unless(DB::table('bgg_discovery_games')->where('bgg_id', $bggId)->exists(), 404);

        $data = $request->validate([
            'priority' => ['required', 'integer', 'between:1,3'],
            'target_price' => ['nullable', 'numeric', 'between:0,999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::table('bgg_purchase_candidates')->upsert([
            ['user_id' => $request->user()->id, 'bgg_id' => $bggId, 'priority' => $data['priority'],
                'target_price' => $data['target_price'] ?? null, 'notes' => $data['notes'] ?? null, 'created_at' => now(), 'updated_at' => now()],
        ], ['user_id', 'bgg_id'], ['priority', 'target_price', 'notes', 'updated_at']);

        return $this->returnToExplorer($request)->with('success', 'Juego guardado en futuras compras.');
    }

    public function destroy(Request $request, int $bggId): RedirectResponse
    {
        DB::table('bgg_purchase_candidates')->where('user_id', $request->user()->id)->where('bgg_id', $bggId)->delete();

        return $this->returnToExplorer($request)->with('success', 'Juego quitado de futuras compras.');
    }

    /** Conserva pestaña y filtros sin permitir redirecciones externas. */
    private function returnToExplorer(Request $request): RedirectResponse
    {
        $return = $request->input('return_to');
        $params = [];
        if (is_string($return) && strlen($return) <= 2048
            && preg_match('~^/discover(?:\?([^#]*))?$~D', $return, $matches)) {
            parse_str($matches[1] ?? '', $input);
            foreach (['tab', 'q', 'players', 'fit', 'min_votes', 'rating', 'duration', 'difficulty', 'category', 'mechanism', 'from_year', 'exclude_owned', 'exclude_shared', 'sort', 'page'] as $name) {
                if (isset($input[$name]) && is_string($input[$name])) {
                    $params[$name] = $input[$name];
                }
            }
        }

        return redirect()->route('discovery.index', $params);
    }
}
