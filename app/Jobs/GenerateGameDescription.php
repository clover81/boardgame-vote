<?php

namespace App\Jobs;

use App\Exceptions\GameDescriptionFailed;
use App\Jobs\Middleware\WaitWhileDescriptionsPaused;
use App\Models\Game;
use App\Services\GameDescriptionGenerator;
use App\Services\OpenAiCooldown;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GenerateGameDescription implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Intentos totales, incluidas las veces que el limitador preventivo
     * (cuota diaria propia) lo devuelve a la cola sin llamar a la IA.
     */
    public int $tries = 100;

    /** Errores reales del proveedor o de la respuesta antes de darlo por fallido. */
    public int $maxExceptions = 3;

    public int $timeout = 150;

    /** Pausa del procesamiento cuando falta la clave o el proveedor la rechaza. */
    public const PAUSE_KEY = 'game-descriptions:paused';

    public const PAUSE_SECONDS = 6 * 60 * 60;

    /** Pausa cuando OpenAI indica saldo o cuota económica agotados. */
    public const QUOTA_PAUSE_SECONDS = 24 * 60 * 60;

    /**
     * Tras fallar del todo, el juego se aparta del rellenado automático
     * durante una semana: los demás siguen avanzando y después se reintenta.
     */
    public const FAILED_GAME_SECONDS = 7 * 24 * 60 * 60;

    /** Espera entre comprobaciones mientras la IA está desactivada o en pausa. */
    public const WAIT_SECONDS = 60 * 60;

    /**
     * Entre errores reales, cada vez más espera (1 h, 3 h, 6 h): la cola se
     * procesa cada hora y no se insiste con el mismo juego.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60 * 60, 3 * 60 * 60, 6 * 60 * 60];
    }

    public function __construct(
        public int $gameId,
        public int $bggId,
        public string $bggDescription,
        public ?int $ownerId = null
    ) {}

    public function uniqueId(): string
    {
        return "game-description:{$this->gameId}";
    }

    /** @return list<WaitWhileDescriptionsPaused|RateLimited> */
    public function middleware(): array
    {
        // Descartar trabajos innecesarios antes del limitador.
        // Así no consumen ni cuota diaria ni créditos de IA.
        if ($this->eligibleGame() === null) {
            return [];
        }

        return [
            // Con la IA desactivada, en pausa o esperando tras un 429 de
            // OpenAI, esperar sin gastar cuota.
            new WaitWhileDescriptionsPaused,

            // Después aplicar los límites preventivos.
            new RateLimited('game-descriptions-ai'),
        ];
    }

    /** La IA está desactivada o en pausa tras un error de configuración o de saldo. */
    public static function paused(): bool
    {
        return ! config('services.game_descriptions.enabled')
            || Cache::has(self::PAUSE_KEY);
    }

    /**
     * Segundos que el trabajo debe esperar antes de llamar a la IA, o null
     * si puede seguir: en pausa, se vuelve a mirar cada hora; tras un 429
     * por límite de uso, lo que indicó OpenAI en Retry-After.
     */
    public static function waitSeconds(): ?int
    {
        if (self::paused()) {
            return self::WAIT_SECONDS;
        }

        $cooldown = app(OpenAiCooldown::class)->secondsRemaining();

        return $cooldown > 0 ? $cooldown : null;
    }

    /** Aplazar el mismo trabajo conserva el bloqueo de ShouldBeUnique. */
    public function postpone(int $seconds): void
    {
        $job = $this->job;
        if ($job === null || $job instanceof SyncJob) {
            return;
        }

        if (! $job instanceof DatabaseJob) {
            $this->release($seconds);

            return;
        }

        // La cola de base de datos reinserta el mismo payload al liberar.
        // Descontar solo esta espera, sin borrar los intentos reales previos.
        $connection = $job->getConnectionName();
        $database = DB::connection(config("queue.connections.{$connection}.connection"));
        $table = config("queue.connections.{$connection}.table", 'jobs');
        $database->transaction(function () use ($database, $table, $job, $seconds) {
            $this->release($seconds);
            $database->table($table)
                ->where('queue', $job->getQueue())
                ->whereNull('reserved_at')
                ->where('payload', $job->getRawBody())
                ->update(['attempts' => max(0, $job->attempts() - 1)]);
        });
    }

    public static function failedGameKey(int $gameId): string
    {
        return "game-descriptions:failed-game:{$gameId}";
    }

    /** El juego falló hace poco y no debe volver a seleccionarse todavía. */
    public static function recentlyFailed(int $gameId): bool
    {
        return Cache::has(self::failedGameKey($gameId));
    }

    /**
     * Laravel lo llama cuando el trabajo falla definitivamente (error
     * permanente o reintentos agotados). El fallo es de este juego: se
     * registra para que la selección automática pase al siguiente.
     */
    public function failed(?\Throwable $exception): void
    {
        Cache::put(
            self::failedGameKey($this->gameId),
            mb_substr($exception?->getMessage() ?? 'Fallo sin detalle', 0, 500),
            self::FAILED_GAME_SECONDS
        );
    }

    private function stillInCollection(bool $lock): bool
    {
        $query = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $this->gameId);

        // Los trabajos antiguos no incluyen ownerId.
        // Para ellos se exige al menos una colección actual.
        if (isset($this->ownerId)) {
            $query->where('gc.created_by', $this->ownerId);
        }

        if ($lock) {
            return $query->lockForUpdate()->first(['gcg.game_id']) !== null;
        }

        return $query->exists();
    }

    private function eligibleGame(bool $lock = false): ?Game
    {
        if (trim($this->bggDescription) === '') {
            return null;
        }

        $query = Game::query()->where('is_active', true);
        if ($lock) {
            $query->lockForUpdate();
        }

        $game = $query->find($this->gameId);
        if (
            ! $game ||
            (int) $game->bgg_id !== $this->bggId ||
            $game->description_source !== 'bgg' ||
            $game->full_description !== null ||
            $game->short_description !== Str::limit($this->bggDescription, 240) ||
            ! $this->stillInCollection($lock)
        ) {
            return null;
        }

        return $game;
    }

    public function handle(
        GameDescriptionGenerator $generator
    ): void {
        // Sin middleware, el trabajador todavía llama a handle. Descartar
        // también los trabajos obsoletos cuando la IA está en pausa.
        $game = $this->eligibleGame();
        if ($game === null) {
            return;
        }

        $wait = self::waitSeconds();
        if ($wait !== null) {
            $this->postpone($wait);

            return;
        }

        // Generar los dos textos en español.
        try {
            $result = $generator->generate(
                $game->name,
                $this->bggDescription
            );
        } catch (GameDescriptionFailed $e) {
            if ($e->kind === 'config') {
                // No es culpa del juego: se pausa todo y el trabajo espera.
                Log::error('Descripciones con IA en pausa: revisa la configuración de OpenAI', [
                    'motivo' => $e->getMessage(),
                ]);
                Cache::put(self::PAUSE_KEY, $e->getMessage(), self::PAUSE_SECONDS);
                $this->postpone(self::PAUSE_SECONDS);

                return;
            }

            if ($e->kind === 'quota') {
                // Saldo agotado: esperar minutos no sirve. Se pausa un día.
                Log::error('Descripciones con IA en pausa: el saldo o la cuota de OpenAI se ha agotado', [
                    'motivo' => $e->getMessage(),
                ]);
                Cache::put(self::PAUSE_KEY, $e->getMessage(), self::QUOTA_PAUSE_SECONDS);
                $this->postpone(self::QUOTA_PAUSE_SECONDS);

                return;
            }

            if ($e->kind === 'rate_limit') {
                // Límite de uso temporal: esperar lo que pidió OpenAI, sin
                // contarlo como error del juego.
                $this->postpone(max(1, app(OpenAiCooldown::class)->secondsRemaining()));

                return;
            }

            if ($e->kind === 'permanent') {
                // Repetir la misma petición daría el mismo error.
                $this->fail($e);

                return;
            }

            // Transitorio: pocos reintentos y cada vez más espaciados.
            throw $e;
        }

        // La llamada externa ya terminó. Comparar de forma estricta bajo
        // bloqueo, incluso si MySQL ignora mayúsculas o acentos.
        DB::transaction(function () use ($game, $result) {
            $current = $this->eligibleGame(lock: true);
            if ($current === null || $current->name !== $game->name) {
                return;
            }

            $current->update([
                'short_description' => $result['short_description'],
                'full_description' => $result['full_description'],
                'description_source' => 'generated',
            ]);
        });
    }
}
