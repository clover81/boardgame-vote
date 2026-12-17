<script setup lang="ts">
import {
    enterCover,
    leaveCover,
    resetTilt,
    tiltCover,
} from '@/lib/catalog-cover-motion';
import GameModeIcons from '@/components/GameModeIcons.vue';
import { vImageFade, vReveal } from '@/lib/reveal-on-scroll';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import {
    ChevronDown,
    Link as ChainIcon,
    UsersRound,
    HourglassCog,
    BrainCog,
} from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { Trophy, Dices, Layers3 } from '@lucide/vue';

import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { catalogPlaytime, formatCatalogPlaytime } from '@/lib/catalog-playtime';
import { normalizeSearchText } from '@/lib/search-text';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';

interface Collection {
    id: number;
    name: string;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: string | number | null;
    game_mode: string | null;
    game_modes: string[];
    short_description: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    ideal_player_counts: number[];
    collections: Collection[];
}

const props = defineProps<{
    catalogToken: string;
    catalogBasePath?: string;
    catalogOwnerName?: string;
    collections: Collection[];
    games: Game[];
}>();

const search = ref('');
const playerCount = ref<number | ''>('');
const collectionId = ref<number | ''>('');
const durationLimit = ref<number | ''>('');
const difficulty = ref<'' | 'light' | 'medium' | 'heavy'>('');
const selectedGameMode = ref('');
const showAdvancedFilters = ref(false);

const brokenCoverUrls = ref(new Map<number, string>());

const markCoverAsBroken = (game: Game) => {
    if (game.image_url) {
        brokenCoverUrls.value.set(game.id, game.image_url);
    }
};

const gameModeLabels: Record<string, string> = {
    competitive: 'Competitivo',
    cooperative: 'Cooperativo',
    semi_cooperative: 'Semicooperativo',
    solo: 'Solitario',
    unclassified: 'Sin clasificar',
};

const catalogGameModes = (game: Game): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [game.max_players === 1 ? 'solo' : 'unclassified'];

const gameModeOptions = computed(() => {
    const availableModes = new Set(props.games.flatMap(catalogGameModes));

    return Object.entries(gameModeLabels).filter(([mode]) =>
        availableModes.has(mode),
    );
});

const playerOptions = computed(() =>
    [...new Set(props.games.flatMap((game) => game.ideal_player_counts))].sort(
        (a, b) => a - b,
    ),
);

const searchTerms = computed(() =>
    normalizeSearchText(search.value).split(' ').filter(Boolean),
);

// Normalizar cada juego una sola vez, únicamente cuando se busque.
const normalizedGameSearch = computed(
    () =>
        new Map<number, { name: string; descriptionWords: string[] }>(
            props.games.map((game) => [
                game.id,
                {
                    name: normalizeSearchText(game.name),
                    descriptionWords: normalizeSearchText(
                        game.short_description ?? '',
                    ).split(' '),
                },
            ]),
        ),
);

// La búsqueda reutiliza esta selección mientras no cambien los otros filtros.
const catalogCandidates = computed(() => {
    const players = Number(playerCount.value);
    const collection = Number(collectionId.value);

    if (
        !players &&
        !collection &&
        durationLimit.value === '' &&
        difficulty.value === '' &&
        selectedGameMode.value === ''
    ) {
        return props.games;
    }

    return props.games.filter((game) => {
        const matchesPlayers =
            !players || game.ideal_player_counts.includes(players);

        const matchesCollection =
            !collection || game.collections.some((c) => c.id === collection);

        const maximumDuration = catalogPlaytime(game).max;
        const matchesDuration =
            durationLimit.value === '' ||
            (maximumDuration !== null &&
                maximumDuration <= durationLimit.value);

        const complexity =
            game.complexity === null ? null : Number(game.complexity);

        const matchesDifficulty =
            difficulty.value === '' ||
            (complexity !== null &&
                Number.isFinite(complexity) &&
                ((difficulty.value === 'light' && complexity <= 2) ||
                    (difficulty.value === 'medium' &&
                        complexity > 2 &&
                        complexity <= 3) ||
                    (difficulty.value === 'heavy' && complexity > 3)));

        const matchesGameMode =
            !selectedGameMode.value ||
            catalogGameModes(game).includes(selectedGameMode.value);

        return (
            matchesPlayers &&
            matchesCollection &&
            matchesDuration &&
            matchesDifficulty &&
            matchesGameMode
        );
    });
});

const filteredGames = computed(() => {
    const terms = searchTerms.value;
    const candidates = catalogCandidates.value;
    if (!terms.length) return candidates;

    const normalizedData = normalizedGameSearch.value;

    // Buscar simultáneamente por título y descripción.
    // No descartar las coincidencias temáticas cuando exista
    // algún título coincidente.
    return candidates.filter((game) => {
        const data = normalizedData.get(game.id);
        if (!data) return false;

        // Cada término puede coincidir con parte del título o con el inicio
        // de una palabra del resumen.
        return terms.every(
            (term) =>
                data.name.includes(term) ||
                data.descriptionWords.some((word) => word.startsWith(term)),
        );
    });
});

type SortBy =
    | 'name'
    | 'name_desc'
    | 'duration_asc'
    | 'duration_desc'
    | 'difficulty_asc'
    | 'difficulty_desc';

const sortBy = ref<SortBy>('name');

type FilterKey =
    | 'search'
    | 'players'
    | 'collection'
    | 'duration'
    | 'difficulty'
    | 'mode';

interface FilterChip {
    key: FilterKey;
    label: string;
}

const activeFilterChips = computed<FilterChip[]>(() => {
    const chips: FilterChip[] = [];

    if (searchTerms.value.length) {
        chips.push({
            key: 'search',
            label: `Buscar: ${search.value.trim()}`,
        });
    }

    if (playerCount.value !== '') {
        chips.push({
            key: 'players',
            label: `Ideal: ${playerCount.value} ${
                Number(playerCount.value) === 1 ? 'jugador' : 'jugadores'
            }`,
        });
    }

    if (collectionId.value !== '') {
        const collection = props.collections.find(
            (c) => c.id === Number(collectionId.value),
        );

        chips.push({
            key: 'collection',
            label: `Colección: ${collection?.name ?? 'Seleccionada'}`,
        });
    }

    if (durationLimit.value !== '') {
        chips.push({
            key: 'duration',
            label: `Hasta ${durationLimit.value} min`,
        });
    }

    if (difficulty.value !== '') {
        const labels = {
            light: 'Ligera',
            medium: 'Media',
            heavy: 'Exigente',
        };

        chips.push({
            key: 'difficulty',
            label: `Dificultad: ${labels[difficulty.value]}`,
        });
    }

    if (selectedGameMode.value !== '') {
        chips.push({
            key: 'mode',
            label:
                gameModeLabels[selectedGameMode.value] ??
                selectedGameMode.value,
        });
    }

    return chips;
});

const advancedFilterCount = computed(
    () =>
        activeFilterChips.value.filter((chip) => chip.key !== 'search').length,
);

const resultsHeading = ref<HTMLHeadingElement | null>(null);

const removeFilter = async (key: FilterKey, event: MouseEvent) => {
    const chip = event.currentTarget as HTMLButtonElement;
    const adjacentChip = chip.nextElementSibling ?? chip.previousElementSibling;

    switch (key) {
        case 'search':
            search.value = '';
            break;
        case 'players':
            playerCount.value = '';
            break;
        case 'collection':
            collectionId.value = '';
            break;
        case 'duration':
            durationLimit.value = '';
            break;
        case 'difficulty':
            difficulty.value = '';
            break;
        case 'mode':
            selectedGameMode.value = '';
            break;
    }

    await nextTick();

    if (adjacentChip instanceof HTMLButtonElement) {
        adjacentChip.focus();
    } else {
        resultsHeading.value?.focus();
    }
};

const currentCatalogFilters = () => ({
    search: search.value,
    playerCount: playerCount.value,
    collectionId: collectionId.value,
    durationLimit: durationLimit.value,
    difficulty: difficulty.value,
    selectedGameMode: selectedGameMode.value,
    sortBy: sortBy.value,
});

const catalogCopyPending = ref(false);
const catalogLinkMessage = ref('');
const manualCatalogLink = ref('');
const manualCatalogLinkInput = ref<HTMLInputElement | null>(null);
let catalogCopyRequest = 0;

watch(
    currentCatalogFilters,
    () => {
        catalogCopyRequest++;
        catalogLinkMessage.value = '';
        manualCatalogLink.value = '';
    },
    { flush: 'sync' },
);

const filteredCatalogQuery = computed(() => {
    const query = new URLSearchParams({ view: 'filtered' });
    for (const [key, value] of Object.entries(currentCatalogFilters())) {
        if (value !== '') query.set(key, String(value));
    }
    return query.toString();
});

const catalogViewQuery = computed(() => {
    if (
        !hasFilters.value &&
        sortBy.value === 'name' &&
        !showAdvancedFilters.value
    ) {
        return '';
    }

    const panel = showAdvancedFilters.value ? 'open' : 'closed';
    return `?${filteredCatalogQuery.value}&panel=${panel}`;
});

const copyFilteredCatalog = async () => {
    if (catalogCopyPending.value) return;

    const request = ++catalogCopyRequest;
    const url = new URL(window.location.pathname, window.location.origin);
    url.search = filteredCatalogQuery.value;

    catalogCopyPending.value = true;
    catalogLinkMessage.value = '';
    manualCatalogLink.value = '';
    try {
        await navigator.clipboard.writeText(url.href);
        if (request !== catalogCopyRequest) return;
        catalogLinkMessage.value = 'Enlace con filtros copiado.';
    } catch {
        if (request !== catalogCopyRequest) return;
        manualCatalogLink.value = url.href;
        catalogLinkMessage.value = 'Puedes copiar el enlace manualmente.';
        await nextTick();
        if (request === catalogCopyRequest)
            manualCatalogLinkInput.value?.focus();
    } finally {
        catalogCopyPending.value = false;
    }
};

const filtersStorageKey = `catalog-filters:${props.catalogToken}`;

// La URL de Inertia está disponible también al renderizar en el servidor.
const params = new URL(usePage().url, 'http://localhost').searchParams;
const hasSharedFilters = params.get('view') === 'filtered';

const restoreCatalogFilters = () => {
    try {
        const filters = hasSharedFilters
            ? Object.fromEntries(params)
            : props.catalogBasePath
              ? JSON.parse(sessionStorage.getItem(filtersStorageKey) ?? 'null')
              : null;

        if (!filters) return;

        search.value = typeof filters.search === 'string' ? filters.search : '';
        const savedPlayerCount = Number(filters.playerCount);
        playerCount.value = playerOptions.value.includes(savedPlayerCount)
            ? savedPlayerCount
            : '';
        const savedCollectionId = Number(filters.collectionId);
        collectionId.value =
            props.collections.find(
                (collection) => collection.id === savedCollectionId,
            )?.id ?? '';
        const savedDuration = Number(filters.durationLimit);
        durationLimit.value = [30, 60, 90, 120, 180].includes(savedDuration)
            ? savedDuration
            : '';
        difficulty.value = ['light', 'medium', 'heavy'].includes(
            filters.difficulty,
        )
            ? filters.difficulty
            : '';
        selectedGameMode.value = gameModeOptions.value.some(
            ([mode]) => mode === filters.selectedGameMode,
        )
            ? filters.selectedGameMode
            : '';
        sortBy.value = [
            'name_desc',
            'duration_asc',
            'duration_desc',
            'difficulty_asc',
            'difficulty_desc',
        ].includes(filters.sortBy)
            ? filters.sortBy
            : 'name';
        const panel = hasSharedFilters ? params.get('panel') : null;
        showAdvancedFilters.value = hasSharedFilters
            ? panel === 'open' ||
              (panel !== 'closed' && advancedFilterCount.value > 0)
            : filters.showAdvancedFilters === true;
    } catch {
        // Los filtros siguen disponibles aunque no se puedan restaurar.
    }
};

// Las colecciones de amigos conservan su recuperación por pestaña.
watch(
    [
        search,
        playerCount,
        collectionId,
        durationLimit,
        difficulty,
        selectedGameMode,
        sortBy,
        showAdvancedFilters,
    ],
    () => {
        if (!props.catalogBasePath) return;

        try {
            sessionStorage.setItem(
                filtersStorageKey,
                JSON.stringify({
                    ...currentCatalogFilters(),
                    showAdvancedFilters: showAdvancedFilters.value,
                }),
            );
        } catch {
            // El filtrado sigue funcionando sin almacenamiento.
        }
    },
);

// Mantener la URL sincronizada con los filtros visibles.
// Se agrupan las pulsaciones para no modificar el historial en cada tecla.
let catalogUrlTimer: ReturnType<typeof setTimeout> | null = null;

const syncCatalogUrl = (onFinish?: () => void) => {
    if (catalogUrlTimer !== null) {
        clearTimeout(catalogUrlTimer);
        catalogUrlTimer = null;
    }

    const target = `${window.location.pathname}${catalogViewQuery.value}`;
    const current = `${window.location.pathname}${window.location.search}`;
    if (target === current) return false;

    router.replace({
        url: target,
        preserveScroll: true,
        preserveState: true,
        onFinish,
    });

    return true;
};

watch(
    [
        search,
        playerCount,
        collectionId,
        durationLimit,
        difficulty,
        selectedGameMode,
        sortBy,
        showAdvancedFilters,
    ],
    () => {
        if (catalogUrlTimer !== null) clearTimeout(catalogUrlTimer);

        catalogUrlTimer = setTimeout(syncCatalogUrl, 300);
    },
);

// Evitar montar todas las tarjetas antes de aplicar un enlace filtrado.
if (hasSharedFilters) {
    restoreCatalogFilters();
} else if (props.catalogBasePath) {
    onMounted(restoreCatalogFilters);
}

onBeforeUnmount(() => {
    stopOpeningListener();
    if (catalogUrlTimer !== null) clearTimeout(catalogUrlTimer);
});

const catalogNameCollator = new Intl.Collator('es');

const sortedGames = computed(() => {
    const terms = searchTerms.value;
    const searchPrefix = terms.join(' ');

    const relevance = (game: Game): number => {
        const name = normalizedGameSearch.value.get(game.id)?.name ?? '';

        if (name.startsWith(searchPrefix)) return 0;
        if (terms.every((term) => name.includes(term))) return 1;

        return 2;
    };

    // Usar el mismo límite que «Tiempo disponible». Un mínimo por sí solo
    // no permite comparar cuánto puede durar la partida.
    const getDuration = (game: Game): number | null =>
        catalogPlaytime(game).max;

    const getDifficulty = (game: Game): number | null => {
        if (game.complexity === null) return null;

        const value = Number(game.complexity);

        return Number.isFinite(value) ? value : null;
    };

    const compareNumbers = (
        a: number | null,
        b: number | null,
        descending = false,
    ): number => {
        // Juegos sin datos siempre al final.
        if (a === null && b === null) return 0;
        if (a === null) return 1;
        if (b === null) return -1;

        return descending ? b - a : a - b;
    };

    const games = [...filteredGames.value];
    const relevanceById =
        sortBy.value === 'name' && terms.length
            ? new Map(games.map((game) => [game.id, relevance(game)]))
            : null;

    return games.sort((a, b) => {
        if (relevanceById) {
            const byRelevance =
                (relevanceById.get(a.id) ?? 2) - (relevanceById.get(b.id) ?? 2);
            if (byRelevance !== 0) return byRelevance;
        }

        let result = 0;

        switch (sortBy.value) {
            case 'name_desc':
                result = catalogNameCollator.compare(b.name, a.name);
                break;

            case 'duration_asc':
                result = compareNumbers(getDuration(a), getDuration(b));
                break;

            case 'duration_desc':
                result = compareNumbers(getDuration(a), getDuration(b), true);
                break;

            case 'difficulty_asc':
                result = compareNumbers(getDifficulty(a), getDifficulty(b));
                break;

            case 'difficulty_desc':
                result = compareNumbers(
                    getDifficulty(a),
                    getDifficulty(b),
                    true,
                );
                break;
        }

        // En caso de empate, ordenar por nombre.
        return result || catalogNameCollator.compare(a.name, b.name);
    });
});

const showCatalogResults = async () => {
    showAdvancedFilters.value = false;
    await nextTick();

    const heading = resultsHeading.value;
    if (!heading) return;

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    heading.scrollIntoView({
        behavior: reduceMotion ? 'auto' : 'smooth',
        block: 'start',
    });

    heading.focus({ preventScroll: true });
};

const clearFilters = async () => {
    search.value = '';
    playerCount.value = '';
    collectionId.value = '';
    durationLimit.value = '';
    difficulty.value = '';
    selectedGameMode.value = '';

    await nextTick();
    resultsHeading.value?.focus();
};

const hasFilters = computed(
    () =>
        searchTerms.value.length > 0 ||
        playerCount.value !== '' ||
        collectionId.value !== '' ||
        durationLimit.value !== '' ||
        difficulty.value !== '' ||
        selectedGameMode.value !== '',
);

const gameDetailsUrl = (gameId: number) => {
    const path = `${props.catalogBasePath ?? `/catalog/${props.catalogToken}`}/games/${gameId}`;
    return `${path}${catalogViewQuery.value}`;
};

const beforeOpeningCatalogCard = (gameId: number) => {
    const detailsUrl = gameDetailsUrl(gameId);

    // Si la escritura de filtros aún está pendiente, actualizar primero la
    // entrada del catálogo para que Atrás recupere la misma vista.
    return !syncCatalogUrl(() => router.visit(detailsUrl));
};

const catalogCardReturnKey = () =>
    `catalog-card-return:${window.location.pathname}`;

// Ficha que se está abriendo: la tarjeta responde al instante mientras
// llega la página, para que no parezca que el toque no ha hecho nada.
const openingGameId = ref<number | null>(null);
const stopOpeningListener = router.on('finish', () => {
    openingGameId.value = null;
});

const markOpeningCard = (event: MouseEvent, gameId: number) => {
    const opensElsewhere =
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey;

    if (!opensElsewhere) openingGameId.value = gameId;
};

const rememberCatalogCard = (event: MouseEvent, gameId: number) => {
    markOpeningCard(event, gameId);

    return rememberListCard(
        catalogCardReturnKey(),
        catalogViewQuery.value,
        event,
        gameId,
    );
};

onBeforeUnmount(() => {
    const id = openingGameId.value;
    if (id !== null)
        leaveCover(
            document.querySelector<HTMLImageElement>(`#catalog-cover-${id}`),
            id,
            false,
        );
});

const restoreCatalogCard = () => {
    restoreListCard(
        catalogCardReturnKey(),
        catalogViewQuery.value,
        'catalog-card-link-',
    );

    enterCover(false);
};

// Evitar analizar varias veces las mismas direcciones externas.
const externalUrlCache = new Map<string, string | undefined>();

const externalUrl = (url: string | null): string | undefined => {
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

const complexityFormatter = new Intl.NumberFormat('es-ES', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

// Tutorial guardado o búsqueda en YouTube en español.
const tutorialUrl = (game: Game): string =>
    externalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;
</script>

<template>
    <Head
        :title="
            catalogOwnerName
                ? `Colección de ${catalogOwnerName}`
                : 'Catálogo de juegos de mesa'
        "
    />

    <div
        class="catalog-premium catalog-public-light min-h-screen bg-[#f7f7f5] text-zinc-950"
    >
        <!-- CABECERA PUBLICA COMPACTA - Clover -->
        <div class="mx-auto max-w-7xl px-4 pt-5 sm:px-8 sm:pt-8">
            <header
                class="relative isolate overflow-hidden rounded-[28px] bg-hero-deep text-white shadow-xl shadow-hero-deep/15 sm:rounded-[32px]"
            >
                <!-- Ilustración independiente del contenido, optimizada y decorativa. -->
                <img
                    src="/images/catalog-shelf-comic.webp"
                    alt=""
                    aria-hidden="true"
                    width="1672"
                    height="941"
                    loading="eager"
                    decoding="async"
                    class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[center_40%] sm:object-[center_35%]"
                />
                <!-- Degradados para garantizar la lectura en móvil y escritorio. -->
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 bg-gradient-to-r from-hero-deep/90 via-hero-mid/35 to-hero-deep/10"
                ></div>
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 bg-gradient-to-t from-hero-mid/70 via-hero-mid/10 to-transparent"
                ></div>

                <div
                    class="relative z-10 flex min-h-[220px] flex-col justify-between gap-4 px-5 py-4 sm:min-h-[360px] sm:gap-10 sm:px-8 sm:py-8 lg:min-h-[390px] lg:px-10 lg:py-9"
                >
                    <div>
                        <Link
                            data-back-link
                            v-if="catalogBasePath"
                            href="/collections#friend-collections"
                            class="mb-5 inline-flex min-h-11 items-center text-sm font-bold text-highlight-ink underline-offset-4 hover:underline focus-visible:underline"
                        >
                            ← Volver a mis colecciones
                        </Link>
                        <div class="flex items-center gap-3 sm:gap-4">
                            <span
                                class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-14"
                                aria-hidden="true"
                            >
                                <Trophy
                                    class="size-6 sm:size-7"
                                    :stroke-width="2.2"
                                />
                            </span>
                            <div class="min-w-0 drop-shadow-sm">
                                <p
                                    class="text-base leading-tight font-black tracking-tight sm:text-xl"
                                >
                                    Juegos de mesa
                                </p>
                                <p
                                    class="mt-1 text-xs font-medium text-zinc-200 sm:text-sm"
                                >
                                    Clover
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8"
                    >
                        <div class="min-w-0 lg:max-w-[70%]">
                            <h1
                                class="max-w-full text-[1.9rem] leading-[1.08] font-black tracking-tight break-words text-white drop-shadow-[0_2px_12px_rgba(0,0,0,0.45)] sm:text-[3rem] lg:text-[3.35rem]"
                            >
                                {{
                                    catalogOwnerName
                                        ? `Colección de ${catalogOwnerName}`
                                        : 'Catálogo de juegos'
                                }}
                            </h1>
                            <p
                                v-if="catalogBasePath"
                                class="mt-3 text-sm font-bold text-highlight-ink"
                            >
                                Solo consulta
                            </p>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-2 text-xs font-bold sm:gap-3 sm:text-sm lg:shrink-0 lg:justify-end"
                        >
                            <span
                                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 bg-hero-mid/65 px-4 py-2 text-white shadow-sm backdrop-blur-sm"
                            >
                                <Dices
                                    class="size-4 shrink-0 text-highlight-ink sm:size-5"
                                    aria-hidden="true"
                                />
                                {{ games.length }}
                                {{ games.length === 1 ? 'juego' : 'juegos' }}
                            </span>
                            <span
                                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 bg-hero-mid/65 px-4 py-2 text-white shadow-sm backdrop-blur-sm"
                            >
                                <Layers3
                                    class="size-4 shrink-0 text-highlight-ink sm:size-5"
                                    aria-hidden="true"
                                />
                                {{ collections.length }}
                                {{
                                    collections.length === 1
                                        ? 'colección'
                                        : 'colecciones'
                                }}
                            </span>
                        </div>
                    </div>
                </div>
            </header>
        </div>

        <main class="mx-auto max-w-7xl px-4 py-5 sm:px-8 sm:py-7">
            <!-- FILTROS -->
            <section class="catalog-premium-panel rounded-3xl p-3.5 sm:p-6">
                <div
                    class="mb-4 flex flex-wrap items-center justify-between gap-3"
                >
                    <h2 class="text-xl font-black">Encuentra tu juego</h2>

                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-brand/20 bg-brand/10 px-3 py-2 text-sm font-bold text-brand-ink transition hover:bg-brand/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand md:hidden"
                        :aria-expanded="showAdvancedFilters"
                        aria-controls="catalog-filter-fields"
                        @click="showAdvancedFilters = !showAdvancedFilters"
                    >
                        {{
                            showAdvancedFilters
                                ? 'Ocultar filtros'
                                : 'Más filtros'
                        }}
                        <span
                            v-if="!showAdvancedFilters && advancedFilterCount"
                            class="rounded-full bg-white px-2 py-0.5 text-xs"
                        >
                            {{ advancedFilterCount }}
                            <span class="sr-only">{{
                                advancedFilterCount === 1 ? 'activo' : 'activos'
                            }}</span>
                        </span>
                        <ChevronDown
                            class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="{ 'rotate-180': showAdvancedFilters }"
                            aria-hidden="true"
                        />
                    </button>

                    <button
                        v-if="hasFilters"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>

                <div
                    v-if="
                        !catalogBasePath &&
                        (hasFilters ||
                            sortBy !== 'name' ||
                            catalogLinkMessage ||
                            catalogCopyPending)
                    "
                    class="mb-4"
                >
                    <button
                        v-if="
                            hasFilters ||
                            sortBy !== 'name' ||
                            catalogCopyPending
                        "
                        type="button"
                        :aria-disabled="catalogCopyPending"
                        class="min-h-11 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 aria-disabled:cursor-wait aria-disabled:opacity-60"
                        @click="copyFilteredCatalog"
                    >
                        {{
                            catalogCopyPending
                                ? 'Copiando…'
                                : 'Copiar enlace con filtros'
                        }}
                    </button>
                    <p role="status" class="text-sm text-zinc-600">
                        {{ catalogLinkMessage }}
                    </p>
                    <input
                        v-if="manualCatalogLink"
                        ref="manualCatalogLinkInput"
                        :value="manualCatalogLink"
                        aria-label="Enlace del catálogo con filtros"
                        class="mt-2 w-full rounded-xl border border-zinc-300 p-2 text-sm"
                        readonly
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                </div>

                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <div>
                        <label for="catalog-search" class="text-sm font-bold">
                            Buscar juego
                        </label>

                        <input
                            id="catalog-search"
                            v-model="search"
                            type="search"
                            placeholder="Nombre o temática"
                            class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                        />
                    </div>

                    <div
                        id="catalog-filter-fields"
                        :class="
                            showAdvancedFilters
                                ? 'contents'
                                : 'hidden md:contents'
                        "
                    >
                        <div>
                            <label
                                for="catalog-players"
                                class="text-sm font-bold"
                            >
                                Jugadores ideales
                            </label>

                            <select
                                id="catalog-players"
                                v-model.number="playerCount"
                                class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Cualquier número</option>
                                <option
                                    v-for="number in playerOptions"
                                    :key="number"
                                    :value="number"
                                >
                                    {{ number }}
                                    {{ number === 1 ? 'jugador' : 'jugadores' }}
                                </option>
                            </select>
                            <p class="mt-2 text-xs text-zinc-500">
                                Solo juegos recomendados para ese número de
                                jugadores.
                            </p>
                        </div>

                        <div>
                            <label
                                for="catalog-collection"
                                class="text-sm font-bold"
                            >
                                Colección
                            </label>

                            <select
                                id="catalog-collection"
                                v-model.number="collectionId"
                                class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Todas las colecciones</option>
                                <option
                                    v-for="collection in collections"
                                    :key="collection.id"
                                    :value="collection.id"
                                >
                                    {{ collection.name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label
                                for="catalog-duration"
                                class="text-sm font-bold"
                            >
                                Tiempo disponible
                            </label>

                            <select
                                id="catalog-duration"
                                v-model.number="durationLimit"
                                class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Cualquier duración</option>
                                <option :value="30">Hasta 30 minutos</option>
                                <option :value="60">Hasta 1 hora</option>
                                <option :value="90">Hasta 1 h 30 min</option>
                                <option :value="120">Hasta 2 horas</option>
                                <option :value="180">Hasta 3 horas</option>
                            </select>
                        </div>

                        <div>
                            <label
                                for="catalog-difficulty"
                                class="text-sm font-bold"
                            >
                                Dificultad
                            </label>

                            <select
                                id="catalog-difficulty"
                                v-model="difficulty"
                                class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Cualquier dificultad</option>
                                <option value="light">
                                    🟢 Ligero (hasta 2)
                                </option>
                                <option value="medium">🟡 Medio (2–3)</option>
                                <option value="heavy">
                                    🔴 Exigente (más de 3)
                                </option>
                            </select>
                        </div>

                        <div>
                            <label
                                for="catalog-game-mode"
                                class="text-sm font-bold"
                            >
                                Tipo de juego
                            </label>

                            <select
                                id="catalog-game-mode"
                                v-model="selectedGameMode"
                                class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Todos los tipos</option>
                                <option
                                    v-for="[mode, label] in gameModeOptions"
                                    :key="mode"
                                    :value="mode"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                <button
                    v-if="showAdvancedFilters || hasFilters"
                    type="button"
                    class="mt-4 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand md:hidden"
                    @click="showCatalogResults"
                >
                    Ver {{ filteredGames.length }}
                    {{ filteredGames.length === 1 ? 'juego' : 'juegos' }}
                    <span aria-hidden="true">↓</span>
                </button>
            </section>

            <!-- FILTROS ACTIVOS -->
            <div
                v-if="activeFilterChips.length"
                class="mt-6 flex flex-wrap items-center gap-2"
                aria-label="Filtros aplicados"
            >
                <span class="mr-1 text-sm font-semibold text-zinc-600">
                    Filtros aplicados:
                </span>

                <button
                    v-for="chip in activeFilterChips"
                    :key="chip.key"
                    type="button"
                    :aria-label="`Quitar filtro ${chip.label}`"
                    class="inline-flex min-h-11 max-w-full min-w-0 items-center gap-2 rounded-full bg-brand/10 px-3 py-2 text-xs font-bold text-brand-ink transition hover:bg-brand/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    @click="removeFilter(chip.key, $event)"
                >
                    <span class="max-w-xs min-w-0 text-left wrap-break-word">
                        {{ chip.label }}
                    </span>
                    <span aria-hidden="true" class="shrink-0">×</span>
                </button>
            </div>

            <!-- RESULTADOS -->
            <div
                class="mb-6 flex flex-wrap items-end justify-between gap-3"
                :class="activeFilterChips.length ? 'mt-5' : 'mt-7'"
            >
                <div>
                    <p
                        class="text-sm font-bold tracking-wider text-brand-ink uppercase"
                    >
                        Explorar biblioteca
                    </p>
                    <h2
                        ref="resultsHeading"
                        tabindex="-1"
                        class="mt-1 text-2xl font-black"
                    >
                        {{
                            hasFilters
                                ? 'Resultados filtrados'
                                : 'Todos los juegos'
                        }}
                    </h2>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <p
                        class="text-sm text-zinc-500"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        {{ filteredGames.length }} de {{ games.length }}
                        {{ games.length === 1 ? 'juego' : 'juegos' }}
                    </p>

                    <label for="catalog-sort" class="sr-only">
                        Ordenar juegos
                    </label>

                    <select
                        id="catalog-sort"
                        v-model="sortBy"
                        class="catalog-premium-control min-h-11 rounded-xl px-3 py-2.5 text-sm font-semibold"
                    >
                        <option value="name">
                            {{
                                search.trim()
                                    ? 'Relevancia (A–Z)'
                                    : 'Nombre (A–Z)'
                            }}
                        </option>
                        <option value="name_desc">Nombre (Z–A)</option>
                        <option value="duration_asc">
                            Duración: más cortos
                        </option>
                        <option value="duration_desc">
                            Duración: más largos
                        </option>
                        <option value="difficulty_asc">
                            Dificultad: más fáciles
                        </option>
                        <option value="difficulty_desc">
                            Dificultad: más difíciles
                        </option>
                    </select>
                </div>
            </div>

            <div
                v-if="filteredGames.length"
                class="grid gap-4 min-[480px]:grid-cols-2 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4"
            >
                <div
                    v-for="(game, index) in sortedGames"
                    :key="game.id"
                    v-reveal
                    class="min-w-0"
                >
                    <article
                        @pointermove="tiltCover"
                        @pointerleave="resetTilt"
                        class="catalog-premium-card group relative flex h-full flex-col overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-sm transition duration-300 hover:border-brand hover:shadow-xl motion-reduce:transition-none"
                        :class="{
                            'border-brand': openingGameId === game.id,
                        }"
                        :aria-busy="openingGameId === game.id"
                    >
                        <!-- Enlace que permite abrir la ficha pulsando
                         sobre cualquier zona libre de la tarjeta -->
                        <Link
                            :id="`catalog-card-link-${game.id}`"
                            :href="gameDetailsUrl(game.id)"
                            :aria-label="`Ver ficha de ${game.name}`"
                            :on-before="() => beforeOpeningCatalogCard(game.id)"
                            @click="rememberCatalogCard($event, game.id)"
                            class="absolute inset-0 z-10 rounded-3xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-brand"
                        />

                        <!-- PORTADA DEL JUEGO -->
                        <div
                            class="catalog-premium-cover relative flex aspect-[4/3] items-center justify-center overflow-hidden p-4 min-[480px]:aspect-square sm:p-6"
                        >
                            <span
                                v-if="openingGameId === game.id"
                                class="cover-waiting absolute inset-0 z-[5] grid place-items-center bg-white/45 backdrop-blur-[2px] dark:bg-black/30"
                                aria-hidden="true"
                            >
                                <span
                                    class="size-9 animate-spin rounded-full border-[3px] border-brand/25 border-t-brand motion-reduce:animate-none"
                                />
                            </span>
                            <img
                                v-if="
                                    game.image_url &&
                                    brokenCoverUrls.get(game.id) !==
                                        game.image_url
                                "
                                :src="game.image_url"
                                @error="markCoverAsBroken(game)"
                                :alt="`Portada de ${game.name}`"
                                :loading="index < 2 ? 'eager' : 'lazy'"
                                :fetchpriority="index === 0 ? 'high' : 'auto'"
                                decoding="async"
                                v-image-fade
                                :id="`catalog-cover-${game.id}`"
                                class="catalog-box h-full w-full object-contain drop-shadow-xl"
                            />

                            <div
                                v-else
                                class="flex flex-col items-center gap-2 text-zinc-600"
                            >
                                <span class="text-5xl"
                                    ><PlayingCardsFanIcon
                                        class="mr-1 inline-block size-12 shrink-0 align-[-0.14em] text-brand-ink"
                                        aria-hidden="true"
                                /></span>
                                <span class="text-sm font-medium">
                                    Sin portada disponible
                                </span>
                            </div>
                        </div>

                        <div class="flex min-w-0 flex-1 flex-col p-4 sm:p-5">
                            <div class="sm:min-h-14">
                                <h3
                                    class="line-clamp-2 text-base leading-snug font-black tracking-tight break-words min-[480px]:line-clamp-3 min-[480px]:text-lg sm:line-clamp-2 sm:text-xl"
                                    :title="game.name"
                                >
                                    {{ game.name }}
                                </h3>
                            </div>

                            <!-- Los jugadores ideales no ocultan la portada. -->
                            <div
                                v-if="game.ideal_player_counts.length"
                                class="mt-2"
                            >
                                <span
                                    class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand/10 px-2.5 py-1 text-xs font-bold text-brand-ink min-[480px]:px-3 min-[480px]:py-1.5"
                                >
                                    <UsersRound
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Ideal:
                                    {{ game.ideal_player_counts.join(', ') }}
                                    {{
                                        game.ideal_player_counts.length === 1 &&
                                        game.ideal_player_counts[0] === 1
                                            ? 'jugador'
                                            : 'jugadores'
                                    }}
                                </span>
                            </div>

                            <div
                                class="mt-2 flex flex-wrap items-center gap-1.5 min-[480px]:mt-3 min-[480px]:gap-2"
                            >
                                <span
                                    v-for="mode in catalogGameModes(game)"
                                    :key="mode"
                                    class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold sm:px-3 sm:py-1.5"
                                    :class="{
                                        'bg-blue-100 text-blue-800':
                                            mode === 'cooperative',
                                        'bg-orange-100 text-orange-800':
                                            mode === 'competitive',
                                        'bg-purple-100 text-purple-800':
                                            mode === 'semi_cooperative',
                                        'bg-zinc-100 text-zinc-600':
                                            mode === 'solo' ||
                                            mode === 'unclassified',
                                    }"
                                >
                                    <GameModeIcons
                                        :modes="[mode]"
                                        tone="deep"
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                                    />
                                    {{ gameModeLabels[mode] ?? mode }}
                                </span>

                                <template v-if="game.collections.length">
                                    <span
                                        v-for="(
                                            collection, index
                                        ) in game.collections"
                                        :key="collection.id"
                                        class="inline-block max-w-full min-w-0 rounded-xl bg-brand/10 px-2.5 py-1 text-xs font-bold wrap-anywhere text-brand-ink"
                                        :class="
                                            index >= 2
                                                ? 'hidden sm:inline-block'
                                                : ''
                                        "
                                    >
                                        {{ collection.name }}
                                    </span>

                                    <!-- Resumen de colecciones adicionales en móvil -->
                                    <span
                                        v-if="game.collections.length > 2"
                                        class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-bold text-zinc-600 sm:hidden"
                                    >
                                        +{{ game.collections.length - 2 }}
                                        más
                                    </span>
                                </template>
                            </div>

                            <div
                                class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-zinc-100 pt-2 text-sm font-semibold text-zinc-800 min-[480px]:mt-3 min-[480px]:gap-x-4 min-[480px]:gap-y-2 min-[480px]:pt-3 sm:pt-4"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                                >
                                    <UsersRound
                                        class="size-4 shrink-0 text-brand-ink-strong"
                                        :stroke-width="2.2"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">Jugadores:</span>
                                    {{
                                        game.min_players === null ||
                                        game.max_players === null
                                            ? 'Sin datos'
                                            : game.min_players ===
                                                game.max_players
                                              ? game.min_players
                                              : `${game.min_players}–${game.max_players}`
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                                >
                                    <HourglassCog
                                        class="size-4 shrink-0 text-[#1D4ED8]"
                                        :stroke-width="2.2"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">Duración:</span>
                                    {{ formatCatalogPlaytime(game) }}
                                </span>
                                <span
                                    v-if="game.complexity !== null"
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                                    title="Dificultad sobre 5"
                                >
                                    <BrainCog
                                        class="size-4 shrink-0 text-pink-600"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">Dificultad:</span>
                                    {{
                                        complexityFormatter.format(
                                            Number(game.complexity),
                                        )
                                    }}/5
                                </span>
                            </div>

                            <p
                                v-if="game.short_description"
                                class="mt-3 line-clamp-2 text-sm leading-relaxed text-zinc-600 max-[479px]:hidden sm:mt-4 sm:line-clamp-3"
                            >
                                {{ game.short_description }}
                            </p>

                            <!-- El Link superpuesto ya abre la ficha al pulsar cualquier zona libre. -->
                            <div class="mt-auto pt-1 min-[480px]:pt-4 sm:pt-5">
                                <!-- Enlaces externos independientes de la ficha de nuestra aplicación. -->
                                <div
                                    class="pointer-events-none relative z-20 flex flex-wrap items-center justify-start gap-x-5 gap-y-1 min-[480px]:mb-2 min-[480px]:justify-center"
                                >
                                    <a
                                        v-if="externalUrl(game.bgg_url)"
                                        :href="externalUrl(game.bgg_url)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :aria-label="`Consultar ${game.name} en BoardGameGeek (nueva pestaña)`"
                                        class="pointer-events-auto inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-ink underline-offset-4 transition-colors hover:text-brand-hover hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                    >
                                        BGG
                                        <ChainIcon
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                    </a>

                                    <a
                                        :href="tutorialUrl(game)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :aria-label="`${externalUrl(game.youtube_url) ? 'Ver tutorial' : 'Buscar tutorial'} de ${game.name} (nueva pestaña)`"
                                        class="pointer-events-auto inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-ink underline-offset-4 transition-colors hover:text-brand-hover hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                    >
                                        <YoutubeLogoIcon
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {{
                                            externalUrl(game.youtube_url)
                                                ? 'Ver tutorial'
                                                : 'Buscar tutorial'
                                        }}
                                        <ChainIcon
                                            class="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </div>

                                <div
                                    aria-hidden="true"
                                    class="catalog-premium-action pointer-events-none hidden min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-center text-sm font-extrabold text-white shadow-sm transition-all duration-200 group-focus-within:ring-2 group-focus-within:ring-brand group-focus-within:ring-offset-2 group-hover:bg-brand-hover group-hover:shadow-lg motion-reduce:transition-none min-[480px]:flex"
                                >
                                    Ver ficha del juego
                                    <span aria-hidden="true">→</span>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </div>

            <div
                v-else
                class="rounded-3xl border border-dashed border-zinc-300 bg-white px-6 py-16 text-center"
            >
                <p class="text-4xl">
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-10 shrink-0 align-[-0.14em] text-brand-ink"
                        aria-hidden="true"
                    />
                </p>
                <h3 class="mt-4 text-xl font-black">
                    {{
                        games.length
                            ? 'No hay juegos que coincidan'
                            : 'Todavía no hay juegos en este catálogo'
                    }}
                </h3>
                <p v-if="games.length" class="mt-2 text-sm text-zinc-500">
                    Prueba con otras palabras o elimina alguno de los filtros
                    aplicados.
                </p>
                <button
                    v-if="games.length && hasFilters"
                    type="button"
                    class="mt-5 min-h-11 rounded-xl px-4 font-bold text-brand-ink hover:bg-brand/5 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    @click="clearFilters"
                >
                    Mostrar todos
                </button>
            </div>
        </main>

        <footer
            class="relative mt-12 border-t border-zinc-200 bg-[#f7f7f5] py-8 text-center text-sm text-zinc-500"
        >
            <span class="block sm:inline"
                >Juegos de mesa · Catálogo de juegos compartidos</span
            >

            <!-- CRÉDITOS DE ICONOS - CLOVER -->
            <a
                href="/creditos-iconos.html"
                class="-my-3 ml-2 inline-block py-3 font-semibold text-brand-ink underline-offset-4 hover:underline focus-visible:underline"
                >Créditos de iconos</a
            >
        </footer>

        <ScrollToTopProgress
            :position-context="catalogViewQuery"
            compact-on-mobile
            @position-restored="restoreCatalogCard"
        />
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .cover-waiting {
        animation: show-wait 120ms ease-out 160ms backwards;
    }
    .catalog-box {
        transition:
            opacity 0.52s ease-out,
            transform 0.39s ease-out;
    }
    .reveal-scroll-driven {
        animation-name: catalog-rise;
        animation-range: entry 0% entry 55%;
    }
    .reveal-on-scroll:not(.is-revealed) {
        transform: translateY(6px) scale(0.989);
    }
    .catalog-premium-card:active .catalog-box {
        transform: scale(0.986);
    }
}
@media (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference) {
    .catalog-premium-card:hover .catalog-box {
        transform: perspective(900px) rotateX(var(--cover-x, 0deg))
            rotateY(var(--cover-y, 0deg)) scale(1.026);
        transition:
            opacity 0.52s ease-out,
            transform 0.27s cubic-bezier(0.2, 0.65, 0.3, 1);
    }
}
@keyframes show-wait {
    from {
        opacity: 0;
    }
}
@keyframes catalog-rise {
    from {
        opacity: 0.35;
        transform: translateY(6px) scale(0.989);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
</style>
