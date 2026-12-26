import { catalogPlaytime } from './catalog-playtime';
import { normalizeSearchText } from './search-text';
import type {
    CatalogFilterChip,
    CatalogFilterValues,
    CatalogSortBy,
    PublicCatalogCollection,
    PublicCatalogGame,
} from '@/types/catalog';

type CatalogGame = Pick<
    PublicCatalogGame,
    | 'id'
    | 'name'
    | 'min_playtime'
    | 'max_playtime'
    | 'complexity'
    | 'game_mode'
    | 'game_modes'
    | 'max_players'
    | 'short_description'
    | 'ideal_player_counts'
    | 'collections'
>;

export interface CatalogSearchEntry {
    name: string;
    descriptionWords: string[];
}

export const catalogGameModeLabels: Record<string, string> = {
    competitive: 'Competitivo',
    cooperative: 'Cooperativo',
    semi_cooperative: 'Semicooperativo',
    solo: 'Solitario',
    unclassified: 'Sin clasificar',
};

export const catalogDurationOptions = [30, 60, 90, 120, 180];

const sortOptions: CatalogSortBy[] = [
    'name_desc',
    'duration_asc',
    'duration_desc',
    'difficulty_asc',
    'difficulty_desc',
];

// Modalidades de un juego; sin datos, solitario o sin clasificar.
export const catalogGameModes = (
    game: Pick<CatalogGame, 'game_modes' | 'game_mode' | 'max_players'>,
): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [game.max_players === 1 ? 'solo' : 'unclassified'];

export const catalogSearchTerms = (search: string): string[] =>
    normalizeSearchText(search).split(' ').filter(Boolean);

// Normalizar cada juego una sola vez para buscar.
export const catalogSearchIndex = (
    games: CatalogGame[],
): Map<number, CatalogSearchEntry> =>
    new Map(
        games.map((game) => [
            game.id,
            {
                name: normalizeSearchText(game.name),
                descriptionWords: normalizeSearchText(
                    game.short_description ?? '',
                ).split(' '),
            },
        ]),
    );

const complexityOf = (game: CatalogGame): number | null => {
    if (game.complexity === null) return null;

    const value = Number(game.complexity);

    return Number.isFinite(value) ? value : null;
};

// Filtros distintos de la búsqueda. Sin filtros devuelve la misma lista.
export const filterCatalogGames = <T extends CatalogGame>(
    games: T[],
    filters: Omit<CatalogFilterValues, 'search'>,
): T[] => {
    const players = Number(filters.playerCount);
    const collection = Number(filters.collectionId);

    if (
        !players &&
        !collection &&
        filters.durationLimit === '' &&
        filters.difficulty === '' &&
        filters.selectedGameMode === ''
    ) {
        return games;
    }

    return games.filter((game) => {
        const matchesPlayers =
            !players || game.ideal_player_counts.includes(players);

        const matchesCollection =
            !collection || game.collections.some((c) => c.id === collection);

        const maximumDuration = catalogPlaytime(game).max;
        const matchesDuration =
            filters.durationLimit === '' ||
            (maximumDuration !== null &&
                maximumDuration <= filters.durationLimit);

        const complexity =
            game.complexity === null ? null : Number(game.complexity);

        const matchesDifficulty =
            filters.difficulty === '' ||
            (complexity !== null &&
                Number.isFinite(complexity) &&
                ((filters.difficulty === 'light' && complexity <= 2) ||
                    (filters.difficulty === 'medium' &&
                        complexity > 2 &&
                        complexity <= 3) ||
                    (filters.difficulty === 'heavy' && complexity > 3)));

        const matchesGameMode =
            !filters.selectedGameMode ||
            catalogGameModes(game).includes(filters.selectedGameMode);

        return (
            matchesPlayers &&
            matchesCollection &&
            matchesDuration &&
            matchesDifficulty &&
            matchesGameMode
        );
    });
};

// Como en Mis juegos (GameCatalogSearch): si algún título empieza por lo
// buscado, solo esos; si no, los títulos que contienen todas las palabras.
// Solo si ningún título coincide, cada palabra puede estar también al inicio
// de una palabra del resumen, para no perder las coincidencias temáticas.
// Así «La comu» no trae juegos cuyo resumen dice «la» y «comunicación».
export const searchCatalogGames = <T extends CatalogGame>(
    games: T[],
    terms: string[],
    index: Map<number, CatalogSearchEntry>,
): T[] => {
    if (!terms.length) return games;

    const entries = games.flatMap((game) => {
        const data = index.get(game.id);
        return data ? [{ game, data }] : [];
    });
    const only = (matches: (data: CatalogSearchEntry) => boolean): T[] =>
        entries.filter(({ data }) => matches(data)).map(({ game }) => game);

    const prefix = terms.join(' ');
    const byPrefix = only((data) => data.name.startsWith(prefix));
    if (byPrefix.length) return byPrefix;

    const byTitle = only((data) =>
        terms.every((term) => data.name.includes(term)),
    );
    if (byTitle.length) return byTitle;

    return only((data) =>
        terms.every(
            (term) =>
                data.name.includes(term) ||
                data.descriptionWords.some((word) => word.startsWith(term)),
        ),
    );
};

const nameCollator = new Intl.Collator('es');

// Juegos sin datos siempre al final.
const compareNumbers = (
    a: number | null,
    b: number | null,
    descending = false,
): number => {
    if (a === null && b === null) return 0;
    if (a === null) return 1;
    if (b === null) return -1;

    return descending ? b - a : a - b;
};

// Orden elegido; al buscar por nombre, primero los títulos más relevantes.
export const sortCatalogGames = <T extends CatalogGame>(
    games: T[],
    sortBy: CatalogSortBy,
    terms: string[],
    index: Map<number, CatalogSearchEntry>,
): T[] => {
    const searchPrefix = terms.join(' ');

    const relevance = (game: T): number => {
        const name = index.get(game.id)?.name ?? '';

        if (name.startsWith(searchPrefix)) return 0;
        if (terms.every((term) => name.includes(term))) return 1;

        return 2;
    };

    // El mismo límite que «Tiempo disponible»: un mínimo por sí solo no
    // permite comparar cuánto puede durar la partida.
    const duration = (game: T): number | null => catalogPlaytime(game).max;

    const sorted = [...games];
    const relevanceById =
        sortBy === 'name' && terms.length
            ? new Map(sorted.map((game) => [game.id, relevance(game)]))
            : null;

    return sorted.sort((a, b) => {
        if (relevanceById) {
            const byRelevance =
                (relevanceById.get(a.id) ?? 2) - (relevanceById.get(b.id) ?? 2);
            if (byRelevance !== 0) return byRelevance;
        }

        let result = 0;

        switch (sortBy) {
            case 'name_desc':
                result = nameCollator.compare(b.name, a.name);
                break;
            case 'duration_asc':
                result = compareNumbers(duration(a), duration(b));
                break;
            case 'duration_desc':
                result = compareNumbers(duration(a), duration(b), true);
                break;
            case 'difficulty_asc':
                result = compareNumbers(complexityOf(a), complexityOf(b));
                break;
            case 'difficulty_desc':
                result = compareNumbers(complexityOf(a), complexityOf(b), true);
                break;
        }

        // En caso de empate, por nombre.
        return result || nameCollator.compare(a.name, b.name);
    });
};

const difficultyLabels = {
    light: 'Ligera',
    medium: 'Media',
    heavy: 'Exigente',
};

// Chips de los filtros aplicados, en el orden de los controles.
export const catalogFilterChips = (
    filters: CatalogFilterValues,
    collections: PublicCatalogCollection[],
): CatalogFilterChip[] => {
    const chips: CatalogFilterChip[] = [];

    if (catalogSearchTerms(filters.search).length) {
        chips.push({
            key: 'search',
            label: `Buscar: ${filters.search.trim()}`,
        });
    }

    if (filters.playerCount !== '') {
        chips.push({
            key: 'players',
            label: `Ideal: ${filters.playerCount} ${
                Number(filters.playerCount) === 1 ? 'jugador' : 'jugadores'
            }`,
        });
    }

    if (filters.collectionId !== '') {
        const collection = collections.find(
            (c) => c.id === Number(filters.collectionId),
        );

        chips.push({
            key: 'collection',
            label: `Colección: ${collection?.name ?? 'Seleccionada'}`,
        });
    }

    if (filters.durationLimit !== '') {
        chips.push({
            key: 'duration',
            label: `Hasta ${filters.durationLimit} min`,
        });
    }

    if (filters.difficulty !== '') {
        chips.push({
            key: 'difficulty',
            label: `Dificultad: ${difficultyLabels[filters.difficulty]}`,
        });
    }

    if (filters.selectedGameMode !== '') {
        chips.push({
            key: 'mode',
            label:
                catalogGameModeLabels[filters.selectedGameMode] ??
                filters.selectedGameMode,
        });
    }

    return chips;
};

// Filtros guardados o compartidos: solo se aceptan valores que existan.
export const parseCatalogFilters = (
    raw: Record<string, unknown>,
    options: {
        playerOptions: number[];
        collections: PublicCatalogCollection[];
        gameModes: string[];
    },
): CatalogFilterValues & { sortBy: CatalogSortBy } => {
    const savedPlayerCount = Number(raw.playerCount);
    const savedCollectionId = Number(raw.collectionId);
    const savedDuration = Number(raw.durationLimit);

    return {
        search: typeof raw.search === 'string' ? raw.search : '',
        playerCount: options.playerOptions.includes(savedPlayerCount)
            ? savedPlayerCount
            : '',
        collectionId:
            options.collections.find(
                (collection) => collection.id === savedCollectionId,
            )?.id ?? '',
        durationLimit: catalogDurationOptions.includes(savedDuration)
            ? savedDuration
            : '',
        difficulty:
            raw.difficulty === 'light' ||
            raw.difficulty === 'medium' ||
            raw.difficulty === 'heavy'
                ? raw.difficulty
                : '',
        selectedGameMode:
            typeof raw.selectedGameMode === 'string' &&
            options.gameModes.includes(raw.selectedGameMode)
                ? raw.selectedGameMode
                : '',
        sortBy: sortOptions.includes(raw.sortBy as CatalogSortBy)
            ? (raw.sortBy as CatalogSortBy)
            : 'name',
    };
};

const externalUrlCache = new Map<string, string | undefined>();

// Solo enlaces http y https; se analiza cada dirección una vez.
export const catalogExternalUrl = (url: string | null): string | undefined => {
    if (!url) return undefined;

    if (externalUrlCache.has(url)) {
        return externalUrlCache.get(url);
    }

    let safeUrl: string | undefined;

    try {
        const parsed = new URL(url);
        safeUrl = ['http:', 'https:'].includes(parsed.protocol)
            ? parsed.href
            : undefined;
    } catch {
        safeUrl = undefined;
    }

    externalUrlCache.set(url, safeUrl);
    return safeUrl;
};

// Tutorial guardado o búsqueda en YouTube en español.
export const catalogTutorialUrl = (
    game: Pick<PublicCatalogGame, 'name' | 'youtube_url'>,
): string =>
    catalogExternalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;

/** Encabezado de los resultados según la vista (todos o «Me apetece»). */
export const catalogResultsHeading = (
    wishlistOnly: boolean,
    hasFilters: boolean,
): string => {
    if (wishlistOnly) {
        return hasFilters ? 'Me apetece jugar, filtrados' : 'Me apetece jugar';
    }

    return hasFilters ? 'Resultados filtrados' : 'Todos los juegos';
};

/**
 * Cuántos se ven: del catálogo, o de la lista personal en «Me apetece».
 */
export const catalogResultsCount = ({
    visible,
    total,
    saved,
    wishlistOnly,
}: {
    visible: number;
    total: number;
    saved: number;
    wishlistOnly: boolean;
}): string => {
    if (wishlistOnly) {
        return visible === saved
            ? `${saved} ${saved === 1 ? 'juego' : 'juegos'} en tu lista`
            : `${visible} de ${saved} en tu lista`;
    }

    return `${visible} de ${total} ${total === 1 ? 'juego' : 'juegos'}`;
};
