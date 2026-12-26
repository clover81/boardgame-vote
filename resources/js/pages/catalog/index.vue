<script setup lang="ts">
import { leaveCover, enterCover } from '@/lib/catalog-cover-motion';
import { vReveal } from '@/lib/reveal-on-scroll';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ProgressiveItem from '@/components/ProgressiveItem.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { createProgressiveList } from '@/lib/progressive-list';
import CatalogEmptyState from '@/components/catalog/CatalogEmptyState.vue';
import CatalogFilterChips from '@/components/catalog/CatalogFilterChips.vue';
import CatalogFilters from '@/components/catalog/CatalogFilters.vue';
import CatalogGameCard from '@/components/catalog/CatalogGameCard.vue';
import CatalogHero from '@/components/catalog/CatalogHero.vue';
import { Toaster } from '@/components/ui/sonner';
import WishlistImportOffer from '@/components/wishlist/WishlistImportOffer.vue';
import WishlistViewSwitch from '@/components/wishlist/WishlistViewSwitch.vue';
import {
    useGameWishlist,
    useWishlistImportOffer,
} from '@/composables/useGameWishlist';
import type { WishlistContext } from '@/lib/game-wishlist';
import {
    catalogFilterChips,
    catalogGameModeLabels,
    catalogResultsCount,
    catalogResultsHeading,
    catalogGameModes,
    catalogSearchIndex,
    catalogSearchTerms,
    filterCatalogGames,
    parseCatalogFilters,
    searchCatalogGames,
    sortCatalogGames,
} from '@/lib/catalog-filters';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import type {
    CatalogDifficulty,
    CatalogFilterKey,
    CatalogSortBy,
    PublicCatalogCollection,
    PublicCatalogGame,
} from '@/types/catalog';

const props = defineProps<{
    catalogToken: string;
    catalogBasePath?: string;
    catalogOwnerName?: string;
    collections: PublicCatalogCollection[];
    games: PublicCatalogGame[];
    wishlist?: WishlistContext;
}>();

const savedGames = useGameWishlist(
    () => props.wishlist,
    () => props.games.map((game) => game.id),
);
const wishlistEnabled = computed(() => props.wishlist !== undefined);
const wishlistOnly = ref(false);
const { isSaved, isPending } = savedGames;
const wishlistReady = computed(
    () => savedGames.isServer() || savedGames.state.local !== null,
);
const toggleSaved = (game: PublicCatalogGame) => savedGames.toggle(game);
const catalogGameIds = computed(() => props.games.map((game) => game.id));
const importOffer = useWishlistImportOffer(
    savedGames,
    () => catalogGameIds.value,
);

const search = ref('');
const playerCount = ref<number | ''>('');
const collectionId = ref<number | ''>('');
const durationLimit = ref<number | ''>('');
const difficulty = ref<CatalogDifficulty>('');
const selectedGameMode = ref('');
const showAdvancedFilters = ref(false);

const brokenCoverUrls = ref(new Map<number, string>());

const markCoverAsBroken = (game: PublicCatalogGame) => {
    if (game.image_url) {
        brokenCoverUrls.value.set(game.id, game.image_url);
    }
};

const gameModeOptions = computed(() => {
    const availableModes = new Set(props.games.flatMap(catalogGameModes));

    return Object.entries(catalogGameModeLabels).filter(([mode]) =>
        availableModes.has(mode),
    );
});

const playerOptions = computed(() =>
    [...new Set(props.games.flatMap((game) => game.ideal_player_counts))].sort(
        (a, b) => a - b,
    ),
);

const searchTerms = computed(() => catalogSearchTerms(search.value));

// Normalizar cada juego una sola vez, únicamente cuando se busque.
const normalizedGameSearch = computed(() => catalogSearchIndex(props.games));

// La búsqueda reutiliza esta selección mientras no cambien los otros filtros.
const catalogCandidates = computed(() =>
    filterCatalogGames(props.games, {
        playerCount: playerCount.value,
        collectionId: collectionId.value,
        durationLimit: durationLimit.value,
        difficulty: difficulty.value,
        selectedGameMode: selectedGameMode.value,
    }),
);

const emptySearchIndex: ReturnType<typeof catalogSearchIndex> = new Map();

// Construir el índice solo cuando haya algo que buscar.
const searchIndex = () =>
    searchTerms.value.length ? normalizedGameSearch.value : emptySearchIndex;

// Buscar a la vez por título y descripción.
const filteredGames = computed(() =>
    searchCatalogGames(
        catalogCandidates.value,
        searchTerms.value,
        searchIndex(),
    ),
);

// «Me apetece» se combina con el resto de filtros y con la búsqueda.
const savedFilteredCount = computed(() =>
    savedGames.countSaved(filteredGames.value.map((game) => game.id)),
);
const savedCatalogCount = computed(() =>
    savedGames.countSaved(catalogGameIds.value),
);
const visibleGames = computed(() =>
    wishlistOnly.value
        ? filteredGames.value.filter((game) => savedGames.isSaved(game.id))
        : filteredGames.value,
);

const sortBy = ref<CatalogSortBy>('name');

const activeFilterChips = computed(() =>
    catalogFilterChips(
        {
            search: search.value,
            playerCount: playerCount.value,
            collectionId: collectionId.value,
            durationLimit: durationLimit.value,
            difficulty: difficulty.value,
            selectedGameMode: selectedGameMode.value,
        },
        props.collections,
    ),
);

const advancedFilterCount = computed(
    () =>
        activeFilterChips.value.filter((chip) => chip.key !== 'search').length,
);

const resultsHeading = ref<HTMLHeadingElement | null>(null);

const removeFilter = async (key: CatalogFilterKey, event: MouseEvent) => {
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
const filtersPanel = ref<InstanceType<typeof CatalogFilters> | null>(null);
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

// La lista personal se recuerda al volver, pero no se comparte en el enlace
// con filtros: quien lo abra verá su propia lista, no la tuya.
const catalogViewQuery = computed(() => {
    if (
        !hasFilters.value &&
        sortBy.value === 'name' &&
        !showAdvancedFilters.value &&
        !wishlistOnly.value
    ) {
        return '';
    }

    const panel = showAdvancedFilters.value ? 'open' : 'closed';
    const list = wishlistOnly.value ? '&lista=me-apetece' : '';
    return `?${filteredCatalogQuery.value}${list}&panel=${panel}`;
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
            filtersPanel.value?.focusManualLink();
    } finally {
        catalogCopyPending.value = false;
    }
};

const filtersStorageKey = `catalog-filters:${props.catalogToken}`;

// La URL de Inertia está disponible también al renderizar en el servidor.
const page = usePage();
const params = new URL(page.url, 'http://localhost').searchParams;
const hasSharedFilters = params.get('view') === 'filtered';

const restoreCatalogFilters = () => {
    try {
        const filters = hasSharedFilters
            ? Object.fromEntries(params)
            : props.catalogBasePath
              ? JSON.parse(sessionStorage.getItem(filtersStorageKey) ?? 'null')
              : null;

        if (!filters) return;

        const restored = parseCatalogFilters(filters, {
            playerOptions: playerOptions.value,
            collections: props.collections,
            gameModes: gameModeOptions.value.map(([mode]) => mode),
        });
        search.value = restored.search;
        playerCount.value = restored.playerCount;
        collectionId.value = restored.collectionId;
        durationLimit.value = restored.durationLimit;
        difficulty.value = restored.difficulty;
        selectedGameMode.value = restored.selectedGameMode;
        sortBy.value = restored.sortBy;
        wishlistOnly.value = hasSharedFilters
            ? params.get('lista') === 'me-apetece'
            : filters.wishlistOnly === true;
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
        wishlistOnly,
    ],
    () => {
        if (!props.catalogBasePath) return;

        try {
            sessionStorage.setItem(
                filtersStorageKey,
                JSON.stringify({
                    ...currentCatalogFilters(),
                    showAdvancedFilters: showAdvancedFilters.value,
                    wishlistOnly: wishlistOnly.value,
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
        wishlistOnly,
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

const sortedGames = computed(() =>
    sortCatalogGames(
        visibleGames.value,
        sortBy.value,
        searchTerms.value,
        searchIndex(),
    ),
);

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

// Con cientos de juegos, las fichas se pintan por tramos sin bloquear el
// móvil; lo que se ve, al momento (lib/progressive-list).
const progressive = createProgressiveList({
    ids: () => sortedGames.value.map((game) => game.id),
    storageKey: () =>
        `catalog:${window.location.pathname}${catalogViewQuery.value}`,
    cardElement: (id) =>
        document
            .getElementById(`catalog-card-link-${id}`)
            ?.closest('article') ?? null,
});
progressive.sync();
watch(sortedGames, progressive.sync, { flush: 'pre' });
// Antes de abrir una ficha o salir, se guardan las alturas y lo que estaba
// a la vista para volver al mismo sitio.
const stopSaving = router.on('before', (event) => {
    if (!event.detail.visit.prefetch) progressive.save();
});
const saveOnHide = () => progressive.save();
window.addEventListener('pagehide', saveOnHide);
onBeforeUnmount(() => {
    progressive.save();
    progressive.stop();
    stopSaving();
    window.removeEventListener('pagehide', saveOnHide);
});

// Una función por juego, siempre la misma: una nueva en cada render haría
// repintar todas las fichas (es una prop, no un evento).
const beforeOpeningFns = new Map<number, () => boolean>();
const beforeOpening = (gameId: number) => {
    let fn = beforeOpeningFns.get(gameId);
    if (!fn) {
        fn = () => beforeOpeningCatalogCard(gameId);
        beforeOpeningFns.set(gameId, fn);
    }

    return fn;
};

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

const restoreCatalogCard = async () => {
    await restoreListCard(
        catalogCardReturnKey(),
        catalogViewQuery.value,
        'catalog-card-link-',
        (id) => progressive.reveal(Number(id)),
    );

    enterCover(false);
};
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
            <CatalogHero
                :owner-name="catalogOwnerName"
                :base-path="catalogBasePath"
                :show-home-link="!!page.props.auth?.user"
                :games-count="games.length"
                :collections-count="collections.length"
            />
        </div>

        <main class="mx-auto max-w-7xl px-4 py-5 sm:px-8 sm:py-7">
            <!-- FILTROS -->
            <CatalogFilters
                ref="filtersPanel"
                v-model:search="search"
                v-model:player-count="playerCount"
                v-model:collection-id="collectionId"
                v-model:duration-limit="durationLimit"
                v-model:difficulty="difficulty"
                v-model:selected-game-mode="selectedGameMode"
                v-model:show-advanced-filters="showAdvancedFilters"
                :player-options="playerOptions"
                :collections="collections"
                :game-mode-options="gameModeOptions"
                :advanced-filter-count="advancedFilterCount"
                :has-filters="hasFilters"
                :sort-by="sortBy"
                :shareable="!catalogBasePath"
                :copy-pending="catalogCopyPending"
                :link-message="catalogLinkMessage"
                :manual-link="manualCatalogLink"
                :results-count="visibleGames.length"
                @clear="clearFilters"
                @copy="copyFilteredCatalog"
                @show-results="showCatalogResults"
            />

            <!-- FILTROS ACTIVOS -->
            <CatalogFilterChips
                v-if="activeFilterChips.length"
                :chips="activeFilterChips"
                @remove="removeFilter"
            />

            <WishlistImportOffer
                v-if="wishlistEnabled && importOffer.show.value"
                class="mt-5"
                :count="importOffer.count.value"
                :busy="importOffer.busy.value"
                :message="importOffer.message.value"
                :progress="importOffer.progress.value"
                @accept="importOffer.accept"
                @postpone="importOffer.postpone"
            />

            <!-- RESULTADOS -->
            <div
                class="mb-6 flex flex-wrap items-end justify-between gap-3"
                :class="activeFilterChips.length ? 'mt-5' : 'mt-5 sm:mt-7'"
            >
                <div>
                    <p
                        class="text-sm font-bold tracking-wider text-brand-ink uppercase max-sm:hidden"
                    >
                        Explorar biblioteca
                    </p>
                    <h2
                        ref="resultsHeading"
                        tabindex="-1"
                        class="mt-1 text-2xl font-black"
                    >
                        {{ catalogResultsHeading(wishlistOnly, hasFilters) }}
                    </h2>
                </div>

                <div
                    class="flex max-w-full min-w-0 flex-wrap items-center gap-3"
                >
                    <WishlistViewSwitch
                        v-if="wishlistEnabled"
                        v-model="wishlistOnly"
                        :all-count="filteredGames.length"
                        :saved-count="savedFilteredCount"
                    />
                    <p
                        class="text-sm text-zinc-500"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        <!-- En «Me apetece», sin contar hasta tener la lista. -->
                        {{
                            wishlistOnly && !wishlistReady
                                ? ''
                                : catalogResultsCount({
                                      visible: visibleGames.length,
                                      total: games.length,
                                      saved: savedCatalogCount,
                                      wishlistOnly,
                                  })
                        }}
                    </p>

                    <label for="catalog-sort" class="sr-only">
                        Ordenar juegos
                    </label>

                    <select
                        id="catalog-sort"
                        v-model="sortBy"
                        class="catalog-premium-control min-h-11 max-w-full min-w-0 rounded-xl px-3 py-2.5 text-sm font-semibold"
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
                v-if="visibleGames.length"
                class="grid gap-4 min-[480px]:grid-cols-2 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4"
            >
                <div
                    v-for="(game, index) in sortedGames"
                    :key="game.id"
                    v-reveal
                    class="min-w-0"
                >
                    <ProgressiveItem
                        :list="progressive"
                        :item-id="game.id"
                        placeholder-class="catalog-premium-card min-h-96 rounded-3xl border border-zinc-200 bg-white"
                    >
                        <CatalogGameCard
                            :style="progressive.itemStyle(game.id)"
                            :game="game"
                            :index="index"
                            :opening="openingGameId === game.id"
                            :cover-broken="
                                !!game.image_url &&
                                brokenCoverUrls.get(game.id) === game.image_url
                            "
                            :details-url="gameDetailsUrl(game.id)"
                            :before-open="beforeOpening(game.id)"
                            :saved="
                                wishlistEnabled ? isSaved(game.id) : undefined
                            "
                            :save-pending="isPending(game.id)"
                            @toggle-saved="toggleSaved(game)"
                            @link-click="rememberCatalogCard($event, game.id)"
                            @cover-error="markCoverAsBroken(game)"
                        />
                    </ProgressiveItem>
                </div>
            </div>

            <CatalogEmptyState
                v-else-if="!wishlistOnly || wishlistReady"
                :has-games="games.length > 0"
                :has-filters="hasFilters"
                :wishlist="
                    wishlistOnly
                        ? savedCatalogCount
                            ? 'no-match'
                            : 'empty'
                        : null
                "
                @clear="clearFilters"
                @show-all="wishlistOnly = false"
            />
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

        <Toaster position="bottom-center" :visible-toasts="2" />

        <ScrollToTopProgress
            :position-context="catalogViewQuery"
            compact-on-mobile
            @position-restored="restoreCatalogCard"
        />
    </div>
</template>
