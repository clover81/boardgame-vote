<?php

namespace App\Console\Commands;

use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use JsonException;

class QueueGameDescriptions extends Command
{
    protected $signature = 'games:descriptions-queue
        {--limit=5 : Número máximo de juegos}
        {--apply : Enviar los trabajos a la cola}';

    protected $description = 'Generar descripciones pendientes de BGG';

    private const CHUNK = 100;

    public function handle(): int
    {
        $limit = (int) $this->option('limit');

        if ($limit < 1 || $limit > 300) {
            $this->error('El límite debe estar entre 1 y 300.');

            return self::FAILURE;
        }

        $path = base_path('bgg_descripciones_completas.json');

        if (! is_file($path)) {
            $this->error('No encuentro el JSON de BGG.');

            return self::FAILURE;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            $this->error('No se puede leer el JSON de BGG.');

            return self::FAILURE;
        }

        try {
            $items = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error('El JSON de BGG no es válido: '.$exception->getMessage());

            return self::FAILURE;
        }

        if (! is_array($items)) {
            $this->error('El JSON de BGG debe contener juegos.');

            return self::FAILURE;
        }

        // Validar todo el archivo antes de enviar nada.
        $entries = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                $this->error('El JSON de BGG contiene un juego con datos inválidos.');

                return self::FAILURE;
            }

            $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $bggId = filter_var($item['bgg_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $bggId === false
                || ! is_string($item['name'] ?? null)
                || ! is_string($item['description_bgg'] ?? null)) {
                $this->error('El JSON de BGG contiene un juego con datos inválidos.');

                return self::FAILURE;
            }

            $entries[] = [
                'id' => $id,
                'bgg_id' => $bggId,
                'name' => $item['name'],
                'description' => $item['description_bgg'],
                'short_current' => $item['short_description_current'] ?? null,
            ];
        }

        $pending = [];
        $skippedFailed = 0;

        // Los juegos se consultan por bloques y se para al llegar al límite:
        // con --limit=1 no hace falta recorrer todo el archivo.
        foreach (array_chunk($entries, self::CHUNK) as $chunk) {
            $games = Game::query()
                ->where('is_active', true)
                ->whereHas('collections')
                ->whereIn('id', array_column($chunk, 'id'))
                ->get()
                ->keyBy('id');

            foreach ($chunk as $entry) {
                $game = $games->get($entry['id']);

                if (! $game || ! $this->eligible($game, $entry)) {
                    continue;
                }

                // Falló hace poco: se pasa al siguiente y se reintentará
                // cuando caduque el registro del fallo.
                if (GenerateGameDescription::recentlyFailed($game->id)) {
                    $skippedFailed++;

                    continue;
                }

                $pending[] = [
                    'game' => $game,
                    'description' => $entry['description'],
                ];

                if (count($pending) >= $limit) {
                    break 2;
                }
            }
        }

        $this->info('Juegos aptos seleccionados: '.count($pending).' (límite '.$limit.')');

        if ($skippedFailed > 0) {
            $this->line("Omitidos por un fallo reciente: {$skippedFailed}");
        }

        $selected = $pending;

        foreach ($selected as $item) {
            $this->line('- '.$item['game']->name);
        }

        if (! $this->option('apply')) {
            $this->warn('SOLO VISTA PREVIA. No se ha enviado ningún trabajo.');

            return self::SUCCESS;
        }

        if (! config('services.game_descriptions.enabled')) {
            $this->error('La generación automática está desactivada.');

            return self::FAILURE;
        }

        foreach ($selected as $item) {
            GenerateGameDescription::dispatch(
                $item['game']->id,
                (int) $item['game']->bgg_id,
                $item['description']
            )->onQueue('descriptions');
        }

        $this->info(count($selected).' trabajos enviados a la cola.');

        return self::SUCCESS;
    }

    /**
     * Protege juegos modificados o ya procesados.
     *
     * @param  array{id: int, bgg_id: int, name: string, description: string, short_current: mixed}  $entry
     */
    private function eligible(Game $game, array $entry): bool
    {
        return (int) $game->bgg_id === $entry['bgg_id']
            && $game->name === $entry['name']
            && $game->description_source === 'bgg'
            && $game->full_description === null
            && $game->short_description === $entry['short_current']
            && $game->short_description === Str::limit($entry['description'], 240)
            && trim($entry['description']) !== '';
    }
}
