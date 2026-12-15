<?php

namespace App\Jobs;

use App\Exceptions\GameDescriptionFailed;
use App\Jobs\Middleware\WaitWhileDescriptionsPaused;
use App\Models\Game;
use App\Services\GameDescriptionGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class GenerateGameDescription implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Intentos totales, incluidas las veces que el limitador (cuota diaria,
     * bloqueo por 429) lo devuelve a la cola sin llamar a la IA.
     */
    public int $tries = 100;

    /** Errores reales del proveedor o de la respuesta antes de darlo por fallido. */
    public int $maxExceptions = 3;

    public int $timeout = 150;

    /** Pausa del procesamiento cuando falta la clave o el proveedor la rechaza. */
    public const PAUSE_KEY = 'game-descriptions:paused';

    public const PAUSE_SECONDS = 6 * 60 * 60;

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

    /** @return list<WaitWhileDescriptionsPaused|RateLimited|ThrottlesExceptions> */
    public function middleware(): array
    {
        // Descartar trabajos innecesarios antes del limitador.
        // Así no consumen ni cuota diaria ni créditos de IA.
        $game = Game::query()
            ->whereKey($this->gameId)
            ->where('is_active', true)
            ->first();

        if (
            ! $game ||
            (int) $game->bgg_id !== $this->bggId ||
            $game->description_source !== 'bgg' ||
            $game->full_description !== null ||
            trim($this->bggDescription) === '' ||
            ! $this->stillInCollection()
        ) {
            return [];
        }

        return [
            // Con la IA desactivada o en pausa, esperar sin gastar cuota.
            new WaitWhileDescriptionsPaused,

            // Después comprobar si OpenAI sigue bloqueado.
            (new ThrottlesExceptions(1, 6 * 60 * 60))
                ->by('openai-game-descriptions')
                ->backoff(360)
                ->when(
                    fn (\Throwable $e) => str_contains(
                        $e->getMessage(),
                        'OpenAI HTTP 429'
                    )
                ),

            // Después aplicar los límites preventivos.
            new RateLimited('game-descriptions-ai'),
        ];
    }

    /** La IA está desactivada o en pausa tras un error de configuración. */
    public static function paused(): bool
    {
        return ! config('services.game_descriptions.enabled')
            || Cache::has(self::PAUSE_KEY);
    }

    /**
     * Devuelve el trabajo a la cola como copia nueva, con los intentos a
     * cero: una pausa larga no debe acabar marcándolo como fallido. El
     * original se elimina, así que no queda duplicado.
     */
    public function postpone(int $seconds): void
    {
        $copy = new self($this->gameId, $this->bggId, $this->bggDescription, $this->ownerId);

        Queue::connection($this->job?->getConnectionName() ?? $this->connection)
            ->laterOn($this->job?->getQueue() ?? $this->queue ?? 'descriptions', $seconds, $copy);

        $this->delete();
    }

    private function stillInCollection(): bool
    {
        $query = DB::table('game_collection_game as gcg')
            ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
            ->where('gcg.game_id', $this->gameId);

        // Los trabajos antiguos no incluyen ownerId.
        // Para ellos se exige al menos una colección actual.
        if (isset($this->ownerId)) {
            $query->where('gc.created_by', $this->ownerId);
        }

        return $query->exists();
    }

    public function handle(
        GameDescriptionGenerator $generator
    ): void {
        // Si la IA está desactivada o en pausa, el trabajo espera en la
        // cola: nunca se da por hecho sin haber generado nada.
        if (self::paused()) {
            $this->postpone(self::WAIT_SECONDS);

            return;
        }

        $game = Game::query()
            ->whereKey($this->gameId)
            ->where('is_active', true)
            ->first();

        if (! $game) {
            return;
        }

        // Verificar identidad y procedencia.
        if (
            (int) $game->bgg_id !== $this->bggId ||
            $game->description_source !== 'bgg' ||
            $game->full_description !== null ||
            trim($this->bggDescription) === '' ||
            ! $this->stillInCollection()
        ) {
            return;
        }

        // Recordar el texto existente para detectar
        // posibles modificaciones durante la generación.
        $originalShort = $game->short_description;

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

            if ($e->kind === 'permanent') {
                // Repetir la misma petición daría el mismo error.
                $this->fail($e);

                return;
            }

            // Transitorio o 429: reintentos limitados o su limitador.
            throw $e;
        }

        // Guardar solamente si el juego sigue intacto.
        DB::table('games')
            ->where('id', $this->gameId)
            ->where('bgg_id', $this->bggId)
            ->where('description_source', 'bgg')
            ->whereNull('full_description')
            ->where('short_description', $originalShort)
            ->where('is_active', true)
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('game_collection_game as gcg')
                    ->join('game_collections as gc', 'gc.id', '=', 'gcg.game_collection_id')
                    ->whereColumn('gcg.game_id', 'games.id');

                if (isset($this->ownerId)) {
                    $query->where('gc.created_by', $this->ownerId);
                }
            })
            ->update([
                'short_description' => $result['short_description'],

                'full_description' => $result['full_description'],

                'description_source' => 'generated',

                'updated_at' => now(),
            ]);
    }
}
