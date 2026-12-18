<?php

namespace App\Http\Controllers;

use App\Jobs\SyncBggCollection;
use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use App\Services\BggSyncRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class GameCollectionController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LISTADO
    |--------------------------------------------------------------------------
    */

    public function index(
        Request $request,
        BggSyncRecoveryService $recovery,
        BggRetryCooldown $cooldown
    ): Response {
        // Recuperar solicitudes antiguas sin trabajo asociado solo cuando
        // el propietario consulta sus colecciones. No hace falta un cron.
        $recovery->recoverForUser((int) $request->user()->id);

        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    $request->user()->id
                )
                ->withCount([
                    'games' => fn ($query) => $query
                        ->where('games.is_active', true),
                ])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(
                    fn ($collection) => [
                        'id' => $collection->id,

                        'name' => $collection->name,

                        'bgg_username' => $collection->bgg_username,
                        'bgg_sync_status' => $collection->bgg_sync_status ?? 'idle',
                        'bgg_sync_started_at' => $collection->bgg_sync_started_at,
                        'bgg_last_synced_at' => $collection->bgg_last_synced_at,
                        'bgg_sync_error' => $collection->bgg_sync_error,
                        'bgg_retry_until' => $cooldown->retryUntil($collection),
                        'bgg_sync_until' => $cooldown->syncUntil($collection),
                        'bgg_sync_games_added' => (int) $collection->bgg_sync_games_added,
                        'bgg_sync_expansions_added' => (int) $collection->bgg_sync_expansions_added,
                        'bgg_sync_expansions_pending' => (int) $collection->bgg_sync_expansions_pending,
                        'bgg_sync_report' => $this->bggSyncReport($collection),

                        'is_default' => $collection->is_default,

                        'is_public' => (bool) $collection->is_public,

                        'games_count' => $collection->games_count,
                    ]
                )
                ->values();

        // Solo colecciones publicas de otras cuentas, en modo lectura.
        // No compartimos credenciales BGG ni datos internos de sincronizacion.
        // Las recargas de estado de BGG solo piden las colecciones propias.
        $friendCollections = fn () => GameCollection::query()
            ->select(['id', 'name', 'created_by'])
            ->where('created_by', '!=', $request->user()->id)
            ->where('is_public', true)
            ->with('creator:id,name')
            ->withCount(['games as games_count' => fn ($query) => $query
                ->where('is_active', true)])
            ->orderBy('name')
            ->get()
            ->map(fn ($collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'owner_name' => $collection->creator->name ?? 'Usuario',
                'games_count' => (int) $collection->games_count,
            ])
            ->values();

        return Inertia::render('collections/index', [
            'collections' => $collections,
            'friendCollections' => $friendCollections,

            'publicCatalogPath' => $collections->contains('is_public', true)
                && $request->user()->catalog_share_token
                    ? route('catalog.public', [
                        'token' => $request->user()->catalog_share_token,
                    ], false)
                    : null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse {
        $validated =
            $request->validate([
                'name' => [
                    'required',
                    'string',
                    'max:255',

                    Rule::unique(
                        'game_collections',
                        'name'
                    )->where(
                        fn ($query) => $query->where(
                            'created_by',
                            $request
                                ->user()
                                ->id
                        )
                    ),
                ],
            ], [
                'name.required' => 'Escribe un nombre para la colección.',
                'name.max' => 'El nombre no puede superar los 255 caracteres.',
                'name.unique' => 'Ya tienes una colección con ese nombre.',
            ]);

        GameCollection::create([
            'created_by' => $request
                ->user()
                ->id,

            'name' => $validated['name'],

            'is_default' => false,
        ]);

        return back()->with(
            'success',
            'Colección creada correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MARCAR COMO PREDETERMINADA
    |--------------------------------------------------------------------------
    */

    public function makeDefault(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        $ownerId = (int) $request->user()->id;

        abort_unless((int) $collection->created_by === $ownerId, 403);

        DB::transaction(function () use ($ownerId, $collection) {
            // Serializar los cambios de colección predeterminada
            // y las eliminaciones del mismo propietario.
            $owner = DB::table('users')
                ->where('id', $ownerId)
                ->lockForUpdate()
                ->first();

            abort_unless($owner !== null, 403);

            // El modelo recibido por la ruta puede estar desactualizado.
            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            GameCollection::query()
                ->where('created_by', $ownerId)
                ->where('id', '<>', $current->id)
                ->where('is_default', '<>', 0)
                ->update(['is_default' => false]);

            // Normalizar tambien una marca historica distinta de 0 y 1.
            // Una actualizacion directa evita que el cast booleano oculte el cambio.
            GameCollection::query()
                ->whereKey($current->id)
                ->where('is_default', '<>', 1)
                ->update(['is_default' => true]);
        }, 3);

        return back()->with(
            'success',
            'Colección predeterminada actualizada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ELIMINAR
    |--------------------------------------------------------------------------
    */

    public function destroy(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        $ownerId = (int) $request->user()->id;

        abort_unless((int) $collection->created_by === $ownerId, 403);

        $error = DB::transaction(function () use ($ownerId, $collection): ?string {
            // Mantener el mismo orden de bloqueo que makeDefault().
            $owner = DB::table('users')
                ->where('id', $ownerId)
                ->lockForUpdate()
                ->first();

            abort_unless($owner !== null, 403);

            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            // Comprobar el estado actual bajo bloqueo.
            if ($current->is_default) {
                return 'No puedes eliminar la colección predeterminada. Marca primero otra colección como predeterminada.';
            }

            if (in_array(
                $current->bgg_sync_status,
                ['pending', 'running'],
                true
            )) {
                return 'No puedes eliminar esta colección mientras se sincroniza con BGG. Espera a que termine.';
            }

            $current->delete();

            return null;
        }, 3);

        if ($error !== null) {
            return back()->withErrors([
                'collection' => $error,
            ]);
        }

        return back()->with(
            'success',
            'Colección eliminada correctamente.'
        );
    }

    public function togglePublic(
        Request $request,
        GameCollection $collection
    ): RedirectResponse {
        $ownerId = (int) $request->user()->id;

        // Solo el propietario puede compartir la colección.
        abort_unless((int) $collection->created_by === $ownerId, 403);

        // Una pestaña antigua no indica qué opción eligió el propietario.
        if (! $request->has('is_public')) {
            return back()->withErrors([
                'collection' => 'No se ha cambiado la visibilidad. Actualiza la página y vuelve a elegir la opción.',
            ]);
        }

        $validated = $request->validate(['is_public' => ['required', 'boolean']]);
        $isPublic = (bool) $validated['is_public'];

        DB::transaction(function () use ($ownerId, $collection, $isPublic) {
            // Mismo orden de bloqueo que makeDefault() y destroy().
            $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
            $current = GameCollection::query()
                ->where('created_by', $ownerId)
                ->lockForUpdate()
                ->findOrFail($collection->id);

            // Repetir «Hacer privada» desde otra pestaña nunca debe publicarla.
            if ((bool) $current->is_public !== $isPublic) {
                $current->is_public = $isPublic;
                $current->save();
            }

            // Todas las colecciones del propietario comparten un unico token.
            if ($isPublic && ! $owner->catalog_share_token) {
                $owner->forceFill([
                    'catalog_share_token' => (string) Str::uuid(),
                ])->save();
            }
        }, 3);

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
        // Solo el propietario puede consultar
        // la sincronización de esta colección.
        abort_unless(
            (int) $collection->created_by ===
            (int) $request->user()->id,
            403
        );

        $username = trim(
            (string) $collection->bgg_username
        );

        if ($username === '') {
            return response()->json([
                'message' => 'Esta colección no está vinculada a ninguna cuenta de BoardGameGeek.',
            ], 422);
        }

        $remaining = $cooldown->secondsRemaining($collection);

        if ($remaining > 0) {
            return response()->json([
                'message' => $cooldown->message($remaining),
                'retry_after_seconds' => $remaining,
            ], 429);
        }

        try {
            $fromCache = Cache::has($collection->bggPreviewCacheKey());

            // Una vista previa repetida durante unos minutos no debe
            // multiplicar las peticiones a BGG (que aplica límites).
            $preview = Cache::remember(
                $collection->bggPreviewCacheKey(),
                now()->addMinutes(5),
                fn () => $bgg->preview($username)
            );
        } catch (\Throwable $exception) {
            report($exception);

            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'No se pudo conectar con BoardGameGeek. Inténtalo más tarde.';

            if (BggRetryCooldown::isRateLimitMessage($message)) {
                $seconds = $cooldown->register($collection);

                return response()->json([
                    'message' => $cooldown->message($seconds),
                    'retry_after_seconds' => $seconds,
                ], 429);
            }

            return response()->json([
                'message' => $message,
            ], 503);
        }

        return response()->json([
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
            ],
            'username' => $username,
            'from_cache' => $fromCache,
            ...$preview,

            // Igual que en la sincronización, una lista vacía de juegos
            // no permite recomendar bajas de forma fiable.
            ...($preview['games'] === [] ? ['removal_review_unavailable' => true] : []),
            'removal_candidates' => $preview['games'] === []
                ? []
                : $bgg->removalCandidates($collection, $preview),
            'expansion_removal_candidates' => $preview['games'] === []
                ? []
                : $bgg->expansionRemovalCandidates($collection, $preview),
        ]);
    }

    public function syncBgg(
        Request $request,
        GameCollection $collection,
        BggRetryCooldown $cooldown,
        BggSyncRecoveryService $recovery
    ): RedirectResponse {
        // Comprobar que la colección pertenece al usuario.
        abort_unless(
            (int) $collection->created_by ===
            (int) $request->user()->id,
            403
        );

        // Comprobar que tiene una cuenta BGG vinculada.
        if (empty($collection->bgg_username)) {
            return back()->withErrors([
                'bgg' => 'Esta colección no está vinculada a BGG.',
            ]);
        }

        // La sincronización necesita una cola real.
        if (config('queue.default') === 'sync') {
            return back()->withErrors([
                'bgg' => 'Debes configurar una cola de trabajos.',
            ]);
        }

        $remaining = $cooldown->secondsRemaining($collection);

        if ($remaining > 0) {
            return back()->withErrors([
                'bgg' => $cooldown->message($remaining),
            ]);
        }

        // La recuperación no depende de visitar previamente el listado.
        // Solo revisar la colección autorizada y volver a leer su estado.
        $recovery->recoverForUser((int) $request->user()->id, (int) $collection->id);
        $collection->refresh();

        $syncRemaining = $cooldown->syncSecondsRemaining($collection);

        if ($syncRemaining > 0) {
            return back()->withErrors([
                'bgg' => $cooldown->syncMessage($syncRemaining),
            ]);
        }

        // Comprobar también la fecha en la actualización atómica: otro
        // trabajador podría haber terminado después de cargar la colección.
        $cutoff = now()->subSeconds(BggRetryCooldown::SUCCESS_SECONDS);
        $updated = GameCollection::query()
            ->whereKey($collection->id)
            ->whereNotIn('bgg_sync_status', [
                'pending',
                'running',
            ])
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('bgg_last_synced_at')
                    ->orWhere('bgg_last_synced_at', '<=', $cutoff);
            })
            ->update([
                'bgg_sync_status' => 'pending',
                'bgg_sync_error' => null,
            ]);

        if ($updated === 0) {
            $current = $collection->fresh();
            if ($current !== null) {
                $syncRemaining = $cooldown->syncSecondsRemaining($current);
                if ($syncRemaining > 0) {
                    return back()->withErrors([
                        'bgg' => $cooldown->syncMessage($syncRemaining),
                    ]);
                }
            }

            return back()->withErrors([
                'bgg' => 'Ya hay una sincronización pendiente o en curso.',
            ]);
        }

        try {
            SyncBggCollection::dispatch($collection->id);
        } catch (\Throwable $exception) {
            report($exception);

            GameCollection::query()
                ->whereKey($collection->id)
                ->where('bgg_sync_status', 'pending')
                ->update([
                    'bgg_sync_status' => 'failed',
                    'bgg_sync_error' => 'No se pudo enviar la sincronización a la cola.',
                ]);

            return back()->withErrors([
                'bgg' => 'No se pudo iniciar la sincronización.',
            ]);
        }

        return back()->with(
            'success',
            'Sincronización enviada a la cola.'
        );
    }

    public function confirmBggRemoval(
        Request $request,
        GameCollection $collection,
        Game $game,
        BggCollectionService $bgg
    ): RedirectResponse {
        // Solo el propietario puede modificar su colección.
        abort_unless(
            (int) $collection->created_by ===
            (int) $request->user()->id,
            403
        );

        if (empty($collection->bgg_username)) {
            return back()->withErrors([
                'bgg' => 'La colección no está vinculada a BGG.',
            ]);
        }

        // El juego debe pertenecer a esta colección.
        abort_unless(
            $collection->games()
                ->where('games.id', $game->id)
                ->exists(),
            404
        );

        $bggId = (int) $game->bgg_id;

        if ($bggId <= 0) {
            return back()->withErrors([
                'bgg' => 'Este juego no tiene identificador BGG.',
            ]);
        }

        // Evitar cambios mientras se sincroniza.
        $collection->refresh();

        if (in_array(
            $collection->bgg_sync_status,
            ['pending', 'running'],
            true
        )) {
            return back()->withErrors([
                'bgg' => 'Hay una sincronización en curso.',
            ]);
        }

        try {
            // La vista previa anterior procede de una consulta BGG real.
            // Una consulta fresca confirma la baja sin hacer cuatro
            // peticiones en cada operación. Si no hay caché, verificamos
            // dos veces de forma independiente.
            $first = Cache::get($collection->bggPreviewCacheKey());
            if (! is_array($first)) {
                $first = $bgg->preview($collection->bgg_username);
                sleep(5);
            }

            $second = $bgg->preview($collection->bgg_username);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'bgg' => BggRetryCooldown::isRateLimitMessage($exception->getMessage())
                    ? 'BGG ha limitado temporalmente las consultas (HTTP 429). Espera unos minutos antes de confirmar la baja. No se ha modificado nada.'
                    : 'No se ha podido verificar la baja con BGG. No se ha modificado nada.',
            ]);
        }

        $firstIds = array_map(
            'intval',
            array_column($first['games'], 'bgg_id')
        );

        $secondIds = array_map(
            'intval',
            array_column($second['games'], 'bgg_id')
        );

        sort($firstIds);
        sort($secondIds);

        // Exigir dos listas completas y coincidentes.
        if (empty($firstIds) || $firstIds !== $secondIds) {
            return back()->withErrors([
                'bgg' => 'BGG ha devuelto resultados diferentes. No se ha aplicado la baja por seguridad.',
            ]);
        }

        // Si vuelve a estar en BGG, no podemos retirarlo.
        if (in_array($bggId, $secondIds, true)) {
            return back()->withErrors([
                'bgg' => 'Este juego vuelve a aparecer como propio en BGG. No se ha retirado.',
            ]);
        }

        // Evitar desvincular un juego si ha comenzado
        // otra sincronización durante las consultas a BGG.
        $removed = DB::transaction(function () use ($collection, $game) {
            $current = GameCollection::query()
                ->lockForUpdate()
                ->findOrFail($collection->id);

            if ($this->bggSyncChangedDuringRemoval($collection, $current)) {
                return false;
            }

            // Desvincular únicamente esta colección.
            // La ficha, otras colecciones y el historial se conservan.
            $current->games()->detach($game->id);

            return true;
        });

        if (! $removed) {
            return back()->withErrors([
                'bgg' => 'La sincronización cambió durante la comprobación. Actualiza la vista previa de BGG y vuelve a intentarlo.',
            ]);
        }

        Cache::put($collection->bggPreviewCacheKey(), $second, now()->addMinutes(5));

        return back()->with(
            'success',
            "El juego {$game->name} se ha retirado de tu colección en esta aplicación. Su ficha e historial se conservan."
                .self::orphanedExpansionsNotice($collection, $game, $second)
        );
    }

    /**
     * Las expansiones del juego retirado no se quitan en silencio: alguien
     * puede tener una expansión sin su juego base. Las que siguen en BGG
     * quedan pendientes de juego base; las que ya no están se ofrecen para
     * retirar con su propia confirmación.
     *
     * @param  array{expansions: list<array{bgg_id: int, ...}>, ...}  $preview
     */
    private static function orphanedExpansionsNotice(GameCollection $collection, Game $game, array $preview): string
    {
        $expansions = $collection->expansions()
            ->where('expansions.game_id', $game->id)
            ->orderBy('expansions.name')
            ->get(['expansions.name', 'expansions.bgg_id']);

        if ($expansions->isEmpty()) {
            return '';
        }

        $ownedIds = array_fill_keys(array_map('intval', array_column($preview['expansions'], 'bgg_id')), true);
        [$identified, $unknown] = $expansions->partition(
            fn ($expansion) => $expansion->bgg_id !== null
        );
        [$owned, $gone] = $identified->partition(
            fn ($expansion) => isset($ownedIds[(int) $expansion->bgg_id])
        );
        $names = fn ($list) => $list->pluck('name')->join(', ', ' y ');

        $notice = '';
        if ($owned->isNotEmpty()) {
            $notice .= ' Se conserva'.($owned->count() === 1 ? '' : 'n').' '.$names($owned)
                .': sigue'.($owned->count() === 1 ? '' : 'n').' en tu BGG y quedará'.($owned->count() === 1 ? '' : 'n')
                .' pendiente'.($owned->count() === 1 ? '' : 's').' de su juego base.';
        }
        if ($gone->isNotEmpty()) {
            $notice .= ' '.$names($gone).' ya no figura'.($gone->count() === 1 ? '' : 'n')
                .' en tu BGG: puedes retirarla'.($gone->count() === 1 ? '' : 's').' desde la revisión de bajas.';
        }

        if ($unknown->isNotEmpty()) {
            $notice .= ' Se conserva'.($unknown->count() === 1 ? '' : 'n').' '.$names($unknown)
                .'. No se pudo comprobar su estado en BGG por falta de identificador.';
        }

        return $notice;
    }

    public function confirmBggExpansionRemoval(
        Request $request,
        GameCollection $collection,
        Expansion $expansion,
        BggCollectionService $bgg
    ): RedirectResponse {
        // Solo el propietario puede modificar su colección.
        abort_unless(
            (int) $collection->created_by ===
            (int) $request->user()->id,
            403
        );

        if (empty($collection->bgg_username)) {
            return back()->withErrors([
                'bgg' => 'Esta colección no está vinculada a BGG.',
            ]);
        }

        // La expansión debe estar vinculada a esta colección.
        abort_unless(
            $collection->expansions()
                ->where('expansions.id', $expansion->id)
                ->exists(),
            404
        );

        $bggId = (int) $expansion->bgg_id;

        if ($bggId <= 0) {
            return back()->withErrors([
                'bgg' => 'La expansión no tiene identificador BGG.',
            ]);
        }

        $collection->refresh();

        if (in_array(
            $collection->bgg_sync_status,
            ['pending', 'running'],
            true
        )) {
            return back()->withErrors([
                'bgg' => 'Hay una sincronización en curso.',
            ]);
        }

        try {
            // Reutilizamos la vista previa reciente como primera prueba;
            // la segunda SIEMPRE se consulta directamente a BGG.
            $first = Cache::get($collection->bggPreviewCacheKey());
            if (! is_array($first)) {
                $first = $bgg->preview($collection->bgg_username);
                sleep(5);
            }

            $second = $bgg->preview($collection->bgg_username);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'bgg' => BggRetryCooldown::isRateLimitMessage($exception->getMessage())
                    ? 'BGG ha limitado temporalmente las consultas (HTTP 429). Espera unos minutos antes de confirmar la baja. No se ha modificado nada.'
                    : 'No se pudo verificar la baja en BGG. No se ha modificado nada.',
            ]);
        }

        $firstIds = array_map(
            'intval',
            array_column($first['expansions'], 'bgg_id')
        );

        $secondIds = array_map(
            'intval',
            array_column($second['expansions'], 'bgg_id')
        );

        sort($firstIds);
        sort($secondIds);

        // Puede no quedar ninguna expansión en BGG. Eso es válido:
        // exigimos listas de expansiones idénticas y, además, una lista
        // no vacía y estable de juegos propios en ambas respuestas.
        $firstGames = array_map('intval', array_column($first['games'], 'bgg_id'));
        $secondGames = array_map('intval', array_column($second['games'], 'bgg_id'));
        sort($firstGames);
        sort($secondGames);

        if (
            $firstIds !== $secondIds ||
            empty($firstGames) ||
            $firstGames !== $secondGames
        ) {
            return back()->withErrors([
                'bgg' => 'BGG ha devuelto resultados inconsistentes. No se ha aplicado la baja.',
            ]);
        }

        // Si la expansión vuelve a aparecer como propia,
        // no permitir retirarla.
        if (in_array($bggId, $secondIds, true)) {
            return back()->withErrors([
                'bgg' => 'La expansión sigue marcada como propia en BGG.',
            ]);
        }

        // Volver a comprobar el estado antes de desvincular.
        $removed = DB::transaction(
            function () use ($collection, $expansion) {
                $current = GameCollection::query()
                    ->lockForUpdate()
                    ->findOrFail($collection->id);

                if ($this->bggSyncChangedDuringRemoval($collection, $current)) {
                    return false;
                }

                // Eliminar solo la asociación con esta colección.
                $current->expansions()->detach($expansion->id);

                return true;
            }
        );

        if (! $removed) {
            return back()->withErrors([
                'bgg' => 'La sincronización cambió durante la comprobación. Actualiza la vista previa de BGG y vuelve a intentarlo.',
            ]);
        }

        Cache::put($collection->bggPreviewCacheKey(), $second, now()->addMinutes(5));

        return back()->with(
            'success',
            "La expansión {$expansion->name} se ha retirado de tu colección en esta aplicación. Su ficha se conserva."
        );
    }

    /** @return array<string, mixed>|null */
    private function bggSyncReport(GameCollection $collection): ?array
    {
        /** @var array<string, mixed>|null $report */
        $report = $collection->bgg_sync_report;

        if ($report === null || $collection->bgg_sync_status !== 'completed') {
            return $report;
        }

        // Conservar el informe histórico, pero no ofrecer bajas de elementos
        // que ya no están asociados o cuyo identificador BGG ha cambiado.
        /** @var list<array{id: int, bgg_id: int, name: string}> $games */
        $games = $report['removal_candidates'] ?? [];
        if ($games !== []) {
            $current = $collection->games()
                ->whereIn('games.id', array_column($games, 'id'))
                ->pluck('games.bgg_id', 'games.id');
            $report['removal_candidates'] = array_values(array_filter(
                $games,
                fn (array $candidate) => (int) $current->get($candidate['id']) === $candidate['bgg_id']
            ));
        }

        /** @var list<array{id: int, bgg_id: int, name: string, game_id: int}> $expansions */
        $expansions = $report['expansion_removal_candidates'] ?? [];
        if ($expansions !== []) {
            $current = $collection->expansions()
                ->whereIn('expansions.id', array_column($expansions, 'id'))
                ->pluck('expansions.bgg_id', 'expansions.id');
            $report['expansion_removal_candidates'] = array_values(array_filter(
                $expansions,
                fn (array $candidate) => (int) $current->get($candidate['id']) === $candidate['bgg_id']
            ));
        }

        return $report;
    }

    private function bggSyncChangedDuringRemoval(GameCollection $before, GameCollection $current): bool
    {
        $fields = ['bgg_username', 'bgg_sync_status', 'bgg_sync_started_at', 'bgg_last_synced_at'];

        return $before->only($fields) !== $current->only($fields);
    }
}
