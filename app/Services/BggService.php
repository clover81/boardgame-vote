<?php

namespace App\Services;

use App\Support\BggDiscoveryData;
use App\Support\BggResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

/**
 * @phpstan-type SearchResult array{
 *     bgg_id: int, name: string, year: int|null, image_url: string|null, thumbnail_url: string|null, bgg_url: string
 * }
 * @phpstan-type GameDetails array{
 *     bgg_id?: int, name?: string, image_url?: string|null, thumbnail_url?: string|null, year_published?: int|null,
 *     min_players?: int|null, max_players?: int|null, min_playtime?: int|null, max_playtime?: int|null,
 *     playing_time?: int|null, complexity?: float|null, suggested_ideal_player_counts?: list<int>,
 *     description?: string, bgg_url?: string
 * }
 * @phpstan-type ExpansionDetails array{
 *     bgg_id: int, name: string, year_published: int|null, image_url: string|null, thumbnail_url: string|null, bgg_url: string
 * }
 * @phpstan-type LinkGameDetails array{
 *     id: int, name: string, year_published: int|null, image_url: string|null,
 *     min_players: int|null, max_players: int|null, min_playtime: int|null, max_playtime: int|null,
 *     complexity: float|null, bgg_url: string
 * }
 */
class BggService
{
    private string $baseUrl;

    private string $token;

    public function __construct()
    {
        $this->baseUrl = rtrim(
            (string) config('services.bgg.base_url'),
            '/'
        );

        $this->token = (string) config(
            'services.bgg.token'
        );

        if ($this->token === '') {
            throw new RuntimeException(
                'BGG_API_TOKEN no está configurado.'
            );
        }
    }

    /**
     * Buscar juegos por nombre.
     *
     * @return list<SearchResult>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        return Cache::remember(
            'bgg-search-with-images-v1-'.md5(mb_strtolower($query)),
            now()->addMinutes(30),
            function () use ($query) {
                $xml = $this->request(
                    '/search',
                    [
                        'query' => $query,
                        'type' => 'boardgame',
                    ]
                );

                $results = [];

                foreach ($xml->item as $item) {
                    $primaryName = null;

                    foreach ($item->name as $name) {
                        if (
                            (string) $name['type']
                            === 'primary'
                        ) {
                            $primaryName =
                              (string) $name['value'];

                            break;
                        }
                    }

                    if (! $primaryName) {
                        continue;
                    }

                    $bggId = (int) $item['id'];

                    $results[] = [
                        'bgg_id' => $bggId,
                        'name' => $primaryName,
                        'year' => isset($item->yearpublished['value'])
                          ? (int) $item->yearpublished['value']
                          : null,
                        'image_url' => null,
                        'thumbnail_url' => null,
                        'bgg_url' => 'https://boardgamegeek.com/boardgame/'.$bggId,
                    ];
                }

                $results = array_slice($results, 0, 20);

                if (! $results) {
                    return [];
                }

                // /search no incluye portadas. /thing permite consultar
                // hasta 20 juegos en un único lote, como las expansiones.
                try {
                    $details = $this->request('/thing', [
                        'id' => implode(',', array_column($results, 'bgg_id')),
                        'type' => 'boardgame',
                    ]);

                    $imagesById = [];

                    foreach ($details->item as $item) {
                        $imagesById[(int) $item['id']] = [
                            'image_url' => $this->nullableString($item->image ?? null),
                            'thumbnail_url' => $this->nullableString($item->thumbnail ?? null),
                        ];
                    }

                    foreach ($results as &$result) {
                        if (isset($imagesById[$result['bgg_id']])) {
                            $result = array_merge($result, $imagesById[$result['bgg_id']]);
                        }
                    }
                    unset($result);
                } catch (RuntimeException|ConnectionException $exception) {
                    // Si las imágenes fallan, el buscador sigue siendo utilizable.
                    report($exception);
                }

                return $results;
            }
        );
    }

    /**
     * Obtener los datos principales de un juego.
     *
     * @return GameDetails
     */
    public function game(int $bggId): array
    {
        $game = Cache::remember(
            "bgg-game-v2-{$bggId}",
            now()->addDay(),
            function () use ($bggId) {
                $xml = $this->request(
                    '/thing',
                    [
                        'id' => $bggId,
                        'type' => 'boardgame',
                        'stats' => 1,
                    ]
                );

                $item =
                  $xml->item[0] ?? null;

                if (! $item) {
                    throw new RuntimeException(
                        'BGG no ha devuelto el juego solicitado.'
                    );
                }

                $name = '';

                foreach ($item->name as $nameNode) {
                    if (
                        (string) $nameNode['type']
                        === 'primary'
                    ) {
                        $name =
                          (string) $nameNode['value'];

                        break;
                    }
                }

                $complexity = $this->gameComplexity($item);

                $suggestedIdealPlayerCounts =
                  $this->suggestedIdealPlayerCounts($item);

                return [
                    'bgg_id' => (int) $item['id'],

                    'name' => $name,

                    'image_url' => $this->nullableString(
                        $item->image ?? null
                    ),

                    'thumbnail_url' => $this->nullableString(
                        $item->thumbnail ?? null
                    ),

                    'year_published' => $this->attributeInt(
                        $item->yearpublished ?? null
                    ),

                    'min_players' => $this->attributeInt(
                        $item->minplayers ?? null
                    ),

                    'max_players' => $this->attributeInt(
                        $item->maxplayers ?? null
                    ),

                    'min_playtime' => $this->attributeInt(
                        $item->minplaytime ?? null
                    ),

                    'max_playtime' => $this->attributeInt(
                        $item->maxplaytime ?? null
                    ),

                    'playing_time' => $this->attributeInt(
                        $item->playingtime ?? null
                    ),

                    'complexity' => $complexity,

                    'suggested_ideal_player_counts' => $suggestedIdealPlayerCounts,

                    /*
                             * Guardamos la descripción como
                             * referencia, pero no sustituye
                             * nuestra descripción corta en español.
                             */
                    'description' => html_entity_decode(
                        (string) (
                            $item->description
                            ?? ''
                        ),
                        ENT_QUOTES |
                          ENT_HTML5,
                        'UTF-8'
                    ),

                    'bgg_url' => 'https://boardgamegeek.com/boardgame/'
                      .$bggId,
                ];
            }
        );

        if (isset($game['complexity'])) {
            $game['complexity'] = BggGameNumbers::complexity($game['complexity']);
        }

        return $this->normalizePlaytime($game);
    }

    /**
     * Datos completos para el explorador, sin modificar ninguna ficha de la ludoteca.
     *
     * @param  list<int>  $ids
     * @return array<int, array{game: array<string, int|float|string|null>, votes: list<array{players: int, best_votes: int, recommended_votes: int, not_recommended_votes: int}>}>
     */
    public function discoveryDetails(array $ids): array
    {
        if ($ids === [] || count($ids) > 20) {
            throw new RuntimeException('BGG admite un máximo de 20 juegos por consulta.');
        }

        $xml = $this->request('/thing', [
            'id' => implode(',', $ids),
            'type' => 'boardgame',
            'stats' => 1,
        ]);

        $results = [];
        foreach ($xml->item as $item) {
            $id = (int) $item['id'];
            if (in_array($id, $ids, true) && ($data = BggDiscoveryData::parse($item)) !== null) {
                $results[$id] = $data;
            }
        }

        return $results;
    }

    /** @return list<ExpansionDetails> */
    public function expansionsForGame(int $baseBggId): array
    {
        return Cache::remember(
            "bgg-expansions-{$baseBggId}",
            now()->addHours(12),
            function () use ($baseBggId) {
                /*
                 * Primero obtenemos el juego base.
                 */
                $xml = $this->request('/thing', [
                    'id' => $baseBggId,
                    'type' => 'boardgame',
                ]);

                $baseItem = $xml->item[0] ?? null;

                if (! $baseItem) {
                    return [];
                }

                /*
                 * IDs relacionados con el juego mediante boardgameexpansion.
                 */
                $candidateIds = [];

                foreach ($baseItem->link as $link) {
                    if ((string) $link['type'] !== 'boardgameexpansion') {
                        continue;
                    }

                    $id = (int) $link['id'];

                    if ($id > 0) {
                        $candidateIds[] = $id;
                    }
                }

                $candidateIds = array_values(array_unique($candidateIds));

                if (! $candidateIds) {
                    return [];
                }

                $expansions = [];

                /*
                 * Consultamos los detalles en lotes de hasta 20 elementos.
                 */
                foreach (array_chunk($candidateIds, 20) as $chunk) {
                    $expansionXml = $this->request('/thing', [
                        'id' => implode(',', $chunk),
                        'type' => 'boardgameexpansion',
                    ]);

                    foreach ($expansionXml->item as $item) {
                        if (
                            (string) $item['type'] !== 'boardgameexpansion' ||
                            ! $this->itemLinksToGame($item, $baseBggId)
                        ) {
                            continue;
                        }

                        $expansions[] = $this->mapExpansion($item);
                    }
                }

                usort(
                    $expansions,
                    fn (array $a, array $b) => strcasecmp($a['name'], $b['name'])
                );

                return $expansions;
            }
        );
    }

    /** @param array<string, int|string> $query */
    private function request(
        string $path,
        array $query = []
    ): SimpleXMLElement {
        $cooldown = app(BggRequestCooldown::class);
        $cooldown->ensureAvailable();

        $response = BggResponse::send(fn () => Http::withToken(
            $this->token
        )
            ->accept('application/xml')
            ->timeout(20)
            ->get(
                $this->baseUrl.$path,
                $query
            ));
        $cooldown->observe($response);

        BggResponse::ensureReady($response);

        $previousXmlErrorHandling =
          libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string(
                $response->body()
            );

            if ($xml === false) {
                throw new RuntimeException(
                    'No se ha podido interpretar la respuesta de BGG.'
                );
            }

            return $xml;
        } finally {
            libxml_clear_errors();

            libxml_use_internal_errors(
                $previousXmlErrorHandling
            );
        }
    }

    private function gameComplexity(SimpleXMLElement $item): ?float
    {
        return BggGameNumbers::complexity(
            (string) ($item->statistics->ratings->averageweight['value'] ?? '')
        );
    }

    /**
     * @param  GameDetails|LinkGameDetails  $game
     * @return ($game is LinkGameDetails ? LinkGameDetails : GameDetails)
     */
    private function normalizePlaytime(array $game): array
    {
        $range = BggGameNumbers::playtimeRange(
            $game['min_playtime'] ?? null,
            $game['max_playtime'] ?? null
        );

        if (isset($game['min_playtime'])) {
            $game['min_playtime'] = $range['min_playtime'];
        }

        if (isset($game['max_playtime'])) {
            $game['max_playtime'] = $range['max_playtime'];
        }

        if (isset($game['playing_time'])) {
            $game['playing_time'] = BggGameNumbers::playtime($game['playing_time']);
        }

        return $game;
    }

    private function attributeInt(
        mixed $node
    ): ?int {
        if (
            ! $node ||
            ! isset($node['value'])
        ) {
            return null;
        }

        $value = (string) $node['value'];

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }

    private function nullableString(
        mixed $node
    ): ?string {
        if (! $node) {
            return null;
        }

        $value = trim(
            (string) $node
        );

        return $value !== ''
          ? $value
          : null;
    }

    /** @return list<int> */
    private function suggestedIdealPlayerCounts(
        SimpleXMLElement $item
    ): array {
        $idealCounts = [];

        foreach ($item->poll as $poll) {
            if ((string) $poll['name'] !== 'suggested_numplayers') {
                continue;
            }

            foreach ($poll->results as $results) {
                $numPlayers = (string) $results['numplayers'];

                /*
                 * BGG también devuelve valores como 4+, 5+ o 6+.
                 * Nuestra aplicación trabaja con números exactos.
                 */
                if (! ctype_digit($numPlayers)) {
                    continue;
                }

                $best = 0;
                $recommended = 0;
                $notRecommended = 0;

                foreach ($results->result as $result) {
                    $value = (string) $result['value'];
                    $votes = (int) $result['numvotes'];

                    if ($value === 'Best') {
                        $best = $votes;
                    }

                    if ($value === 'Recommended') {
                        $recommended = $votes;
                    }

                    if ($value === 'Not Recommended') {
                        $notRecommended = $votes;
                    }
                }

                /*
                 * Solo es ideal cuando Best gana claramente
                 * para ese número de jugadores.
                 */
                if (
                    $best > 0 &&
                    $best > $recommended &&
                    $best > $notRecommended
                ) {
                    $idealCounts[] = (int) $numPlayers;
                }
            }

            break;
        }

        sort($idealCounts);

        return array_values(array_unique($idealCounts));
    }

    private function itemLinksToGame(
        SimpleXMLElement $item,
        int $baseBggId
    ): bool {
        foreach ($item->link as $link) {
            if ((string) $link['type'] !== 'boardgameexpansion') {
                continue;
            }

            if ((int) $link['id'] === $baseBggId) {
                return true;
            }
        }

        return false;
    }

    /** @return ExpansionDetails */
    private function mapExpansion(
        SimpleXMLElement $item
    ): array {
        $name = null;

        foreach ($item->name as $nameNode) {
            if ((string) $nameNode['type'] === 'primary') {
                $name = (string) $nameNode['value'];
                break;
            }
        }

        $name ??= (string) ($item->name[0]['value'] ?? 'Expansión');

        $bggId = (int) $item['id'];

        return [
            'bgg_id' => $bggId,
            'name' => $name,
            'year_published' => $this->attributeInt($item->yearpublished ?? null) ?: null,
            'image_url' => $this->nullableString($item->image ?? null),
            'thumbnail_url' => $this->nullableString($item->thumbnail ?? null),
            'bgg_url' => 'https://boardgamegeek.com/boardgame/'.$bggId,
        ];
    }

    /** @return list<array{id: int, name: string, year_published: int|null}> */
    public function searchForLink(string $value): array
    {
        $value = trim($value);

        /*
         * Si introduce directamente un ID
         * o una URL de BGG, vamos al juego.
         */
        $directId = $this->extractBggIdForLink($value);

        if ($directId) {
            $game = $this->gameForLink($directId);

            return [[
                'id' => $game['id'],
                'name' => $game['name'],
                'year_published' => $game['year_published'],
            ]];
        }

        $xml = $this->requestXmlForLink(
            'search',
            [
                'query' => $value,
                'type' => 'boardgame',
            ]
        );

        $results = [];

        foreach ($xml->item as $item) {
            $name = null;

            foreach ($item->name as $candidateName) {
                if (
                    (string) $candidateName['type']
                    === 'primary'
                ) {
                    $name =
                        (string) $candidateName['value'];

                    break;
                }
            }

            $name ??=
                (string) ($item->name[0]['value'] ?? '');

            if ($name === '') {
                continue;
            }

            $year = null;

            if (
                isset(
                    $item->yearpublished['value']
                )
            ) {
                $year =
                    (int) $item
                        ->yearpublished['value'];
            }

            $results[] = [
                'id' => (int) $item['id'],

                'name' => $name,

                'year_published' => $year,
            ];
        }

        return array_slice(
            $results,
            0,
            12
        );
    }

    /** @return LinkGameDetails */
    public function gameForLink(
        int $bggId
    ): array {
        $xml = $this->requestXmlForLink(
            'thing',
            [
                'id' => $bggId,
                'type' => 'boardgame',
                'stats' => 1,
            ]
        );

        $item =
            $xml->item[0] ?? null;

        if (! $item) {
            throw new RuntimeException(
                'BGG no ha devuelto el juego solicitado.'
            );
        }

        $name = null;

        foreach ($item->name as $candidateName) {
            if (
                (string) $candidateName['type']
                === 'primary'
            ) {
                $name =
                    (string) $candidateName['value'];

                break;
            }
        }

        $name ??=
            (string) ($item->name[0]['value'] ?? '');

        $image =
            trim(
                (string) $item->image
            );

        $year = null;

        if (
            isset(
                $item->yearpublished['value']
            )
        ) {
            $year =
                (int) $item
                    ->yearpublished['value'];
        }

        $complexity = $this->gameComplexity($item);

        return $this->normalizePlaytime([
            'id' => $bggId,

            'name' => $name,

            'year_published' => $year,

            'image_url' => $image !== ''
                    ? $image
                    : null,

            'min_players' => $this->attributeInt($item->minplayers ?? null),

            'max_players' => $this->attributeInt($item->maxplayers ?? null),

            'min_playtime' => $this->attributeInt($item->minplaytime ?? null),

            'max_playtime' => $this->attributeInt($item->maxplaytime ?? null),

            'complexity' => $complexity,

            'bgg_url' => "https://boardgamegeek.com/boardgame/{$bggId}",
        ]);
    }

    private function extractBggIdForLink(
        string $value
    ): ?int {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        // El ID normal tiene prioridad sobre los números que pueda contener el slug.
        if (preg_match('~boardgame/(\d+)~i', $value, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('~boardgame/[^/]+/(\d+)~i', $value, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /** @param array<string, int|string> $query */
    private function requestXmlForLink(
        string $endpoint,
        array $query = []
    ): SimpleXMLElement {
        $baseUrl =
            rtrim(
                (string) config(
                    'services.bgg.base_url',
                    'https://boardgamegeek.com/xmlapi2'
                ),
                '/'
            );

        $token =
            trim(
                (string) config(
                    'services.bgg.token'
                )
            );

        $request =
            Http::accept(
                'application/xml'
            )
                ->timeout(25);

        if ($token !== '') {
            $request =
                $request->withToken(
                    $token
                );
        }

        $cooldown = app(BggRequestCooldown::class);
        $cooldown->ensureAvailable();

        $response = BggResponse::send(fn () => $request->get(
            "{$baseUrl}/{$endpoint}",
            $query
        ));
        $cooldown->observe($response);

        BggResponse::ensureReady($response, 'Error BGG');

        $previousXmlErrorHandling = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($response->body());

            if ($xml === false) {
                throw new RuntimeException('La respuesta de BGG no contiene XML válido.');
            }

            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousXmlErrorHandling);
        }
    }
}
