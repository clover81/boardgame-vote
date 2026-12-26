<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import { Gamepad2, LibraryBig, Plus, SearchX } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import ProgressiveItem from '@/components/ProgressiveItem.vue';
import { createProgressiveList } from '@/lib/progressive-list';

import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { useListFilters } from '@/composables/useListFilters';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import { gameModeLabels, sortLabels } from '@/lib/game-catalog';
import GameCatalogCard from '@/components/games/GameCatalogCard.vue';
import GameCatalogFilters from '@/components/games/GameCatalogFilters.vue';
import GameFilterChips from '@/components/games/GameFilterChips.vue';
import GroupCollectionsList from '@/components/games/GroupCollectionsList.vue';
import type { CatalogCollectionOption, CatalogGame } from '@/types/games';

const props = defineProps<{
    games: CatalogGame[];

    collections: CatalogCollectionOption[];

    selected_collection_id: number | null;

    selected_played: 'yes' | 'no' | null;

    filters: {
        q: string;
        players: number | null;
        mode: string;
        duration: number | null;
        difficulty: '' | 'light' | 'medium' | 'heavy';
        sort: string;
    };

    groupCollections?: {
        id: number;
        name: string;
        owner_name: string;
        games_count: number;
    }[];
}>();

// Sin juegos propios, lo útil para un amigo son los juegos del grupo.
const groupMode = computed(() => (props.groupCollections ?? []).length > 0);

/*
|--------------------------------------------------------------------------
| Filtros
|--------------------------------------------------------------------------
*/

const search = ref(props.filters.q);
// En móvil, los filtros secundarios se pueden plegar para ver los juegos antes.
const showMobileFilters = ref(false);
const gameMode = ref(props.filters.mode ?? '');
const sortOrder = ref(props.filters.sort ?? 'name');
const playerCount = ref<number | ''>(props.filters.players ?? '');
const selectedCollectionId = ref(props.selected_collection_id);
const playedFilter = ref<'yes' | 'no' | ''>(props.selected_played ?? '');
const durationLimit = ref<number | ''>(props.filters.duration ?? '');
const difficulty = ref<'' | 'light' | 'medium' | 'heavy'>(
    props.filters.difficulty ?? '',
);

const brokenCoverUrls = ref(new Map<number, string>());

const markCoverAsBroken = (game: CatalogGame) => {
    if (game.image_url) {
        brokenCoverUrls.value.set(game.id, game.image_url);
    }
};

const filterQuery = computed(() => ({
    collection_id: selectedCollectionId.value ?? undefined,
    played: playedFilter.value || undefined,
    q: search.value.trim() || undefined,
    players: Number(playerCount.value) || undefined,
    mode: gameMode.value || undefined,
    duration:
        durationLimit.value === '' ? undefined : Number(durationLimit.value),
    difficulty: difficulty.value || undefined,
    sort: sortOrder.value === 'name' ? undefined : sortOrder.value,
}));

const gamesReturnUrl = computed(() => {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(filterQuery.value)) {
        if (value !== undefined) params.set(key, String(value));
    }

    return params.size ? `/games?${params}` : '/games';
});

// Recuperar el desplazamiento solo si corresponde al listado
// realmente cargado, con los mismos filtros y el mismo usuario.
const page = usePage();
const gameCardReturnKey = () =>
    `private-game-card-return:${page.props.auth.user?.id}`;
const rememberPrivateGame = (event: MouseEvent, gameId: number) =>
    rememberListCard(gameCardReturnKey(), gamesReturnUrl.value, event, gameId);
const restorePrivateGame = () =>
    restoreListCard(
        gameCardReturnKey(),
        gamesReturnUrl.value,
        'private-game-card-link-',
        (id) => progressive.reveal(Number(id)),
    );

const gamesPositionContext = computed(() =>
    JSON.stringify([
        page.props.auth.user?.id,
        props.selected_collection_id,
        props.selected_played,
        props.filters.q.trim(),
        props.filters.players,
        props.filters.mode,
        props.filters.duration,
        props.filters.difficulty,
        props.filters.sort,
    ]),
);

// Con cientos de juegos, las fichas se pintan por tramos sin bloquear el
// móvil; lo que se ve, al momento (lib/progressive-list).
const progressive = createProgressiveList({
    ids: () => props.games.map((game) => game.id),
    storageKey: () => `games:${gamesPositionContext.value}`,
    cardElement: (id) =>
        document
            .getElementById(`private-game-card-link-${id}`)
            ?.closest('article') ?? null,
});
progressive.sync();
watch(() => props.games, progressive.sync, { flush: 'pre' });

// Antes de salir de esta vista (otra página u otros filtros), se guardan
// las alturas y lo que estaba a la vista para volver al mismo sitio.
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

const { filterStatus, applyFilters, scheduleFilters, cancelScheduledFilters } =
    useListFilters('/games', () => filterQuery.value);

const scheduleSearch = (event: Event) => {
    if (event instanceof InputEvent && event.isComposing) return;

    // Agrupar desde la primera letra. Vaciar el campo o pulsar Intro sigue siendo inmediato.
    if (search.value.trim() === '') {
        applyFilters();
    } else {
        scheduleFilters(220);
    }
};

const gamesHeadingHero = ref<InstanceType<typeof PhotoHero> | null>(null);
const gamesHeading = computed(() => gamesHeadingHero.value?.heading ?? null);

const revealGames = async () => {
    showMobileFilters.value = false;
    await nextTick();

    const results = document.getElementById('games-results');
    if (!results) return;

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    results.scrollIntoView({
        behavior: reduceMotion ? 'auto' : 'smooth',
        block: 'start',
    });

    results.focus({ preventScroll: true });
};

const clearFilters = async () => {
    search.value = '';
    sortOrder.value = 'name';
    gameMode.value = '';
    durationLimit.value = '';
    difficulty.value = '';
    playerCount.value = '';
    selectedCollectionId.value = null;
    playedFilter.value = '';
    showMobileFilters.value = false;
    applyFilters();
    await nextTick();
    gamesHeading.value?.focus();
};

const advancedFilterCount = computed(
    () =>
        Number(playerCount.value !== '') +
        Number(gameMode.value !== '') +
        Number(durationLimit.value !== '') +
        Number(difficulty.value !== '') +
        Number(selectedCollectionId.value !== null) +
        Number(playedFilter.value !== ''),
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        advancedFilterCount.value > 0 ||
        sortOrder.value !== 'name',
);

const selectedCollectionIsEmpty = computed(
    () =>
        props.collections.find(
            (collection) => collection.id === props.selected_collection_id,
        )?.games_count === 0,
);

type FilterKey =
    | 'search'
    | 'players'
    | 'collection'
    | 'duration'
    | 'difficulty'
    | 'mode'
    | 'sort'
    | 'played';
type FilterChip = { key: FilterKey; label: string };

const activeFilterChips = computed<FilterChip[]>(() => {
    const chips: FilterChip[] = [];

    if (search.value.trim()) {
        chips.push({ key: 'search', label: `Buscar: ${search.value.trim()}` });
    }
    if (playerCount.value !== '') {
        const count = Number(playerCount.value);
        chips.push({
            key: 'players',
            label: `Ideal: ${count} ${count === 1 ? 'jugador' : 'jugadores'}`,
        });
    }
    if (selectedCollectionId.value !== null) {
        const collection = props.collections.find(
            (c) => c.id === Number(selectedCollectionId.value),
        );
        chips.push({
            key: 'collection',
            label: `Colección: ${collection?.name ?? 'Seleccionada'}`,
        });
    }
    if (playedFilter.value !== '') {
        chips.push({
            key: 'played',
            label:
                playedFilter.value === 'yes'
                    ? 'Con partidas registradas'
                    : 'Sin partidas registradas',
        });
    }
    if (durationLimit.value !== '') {
        const durationLabels: Record<number, string> = {
            30: 'Hasta 30 min',
            60: 'Hasta 1 hora',
            90: 'Hasta 1 h 30 min',
            120: 'Hasta 2 horas',
            180: 'Hasta 3 horas',
        };
        chips.push({
            key: 'duration',
            label:
                durationLabels[Number(durationLimit.value)] ??
                `Hasta ${durationLimit.value} min`,
        });
    }
    if (difficulty.value !== '') {
        const difficultyLabels = {
            light: 'Ligera',
            medium: 'Media',
            heavy: 'Exigente',
        };
        chips.push({
            key: 'difficulty',
            label: `Dificultad: ${difficultyLabels[difficulty.value]}`,
        });
    }
    if (gameMode.value !== '') {
        chips.push({
            key: 'mode',
            label: gameModeLabels[gameMode.value] ?? gameMode.value,
        });
    }
    if (sortOrder.value !== 'name') {
        chips.push({
            key: 'sort',
            label: `Orden: ${sortLabels[sortOrder.value]}`,
        });
    }
    return chips;
});

const removeFilter = async (key: FilterKey, event: MouseEvent) => {
    const button = event.currentTarget as HTMLButtonElement;
    const adjacentChip =
        button.nextElementSibling ?? button.previousElementSibling;

    switch (key) {
        case 'search':
            search.value = '';
            break;
        case 'players':
            playerCount.value = '';
            break;
        case 'collection':
            selectedCollectionId.value = null;
            break;
        case 'duration':
            durationLimit.value = '';
            break;
        case 'difficulty':
            difficulty.value = '';
            break;
        case 'mode':
            gameMode.value = '';
            break;
        case 'sort':
            sortOrder.value = 'name';
            break;
        case 'played':
            playedFilter.value = '';
            break;
    }
    applyFilters();

    await nextTick();

    if (adjacentChip instanceof HTMLButtonElement) {
        adjacentChip.focus();
    } else {
        document.getElementById('game-search')?.focus();
    }
};
</script>

<template>
    <Head title="Mi colección" />

    <div
        class="games-premium clover-premium @container/games mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
    >
        <!-- ================================================== -->
        <!-- CABECERA                                           -->
        <!-- ================================================== -->

        <Link
            data-back-link
            v-if="selected_collection_id !== null"
            href="/collections"
            class="mb-4 inline-flex min-h-11 items-center rounded-md text-sm font-semibold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:focus-visible:outline-highlight"
        >
            <span aria-hidden="true" class="mr-1.5">←</span> Volver a
            colecciones
        </Link>

        <PhotoHero
            ref="gamesHeadingHero"
            :title="groupMode ? 'Juegos del grupo' : 'Mis juegos'"
            :subtitle="
                groupMode
                    ? 'Todos los juegos que tenemos para jugar.'
                    : 'Los juegos que tienes para jugar.'
            "
            kicker="Ludoteca"
            :icon="Gamepad2"
        />

        <div
            class="mt-3 flex flex-col gap-3 @min-[40rem]/games:flex-row @min-[40rem]/games:items-center @min-[40rem]/games:justify-between"
        >
            <div v-if="!groupMode" class="grid @min-[40rem]/games:flex">
                <Link
                    :href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}${selectedCollectionId === null ? '' : `&collection_id=${selectedCollectionId}`}`"
                    @start="cancelScheduledFilters"
                    class="premium-primary inline-flex min-h-11 min-w-0 items-center justify-center rounded-xl px-5 py-2.5 text-center font-bold sm:min-h-12"
                >
                    <Plus class="mr-2 size-5 shrink-0" aria-hidden="true" />
                    Añadir juego
                </Link>
            </div>
        </div>

        <!-- Juegos del grupo: el amigo sin juegos propios va directo a ellos. -->
        <GroupCollectionsList
            v-if="groupMode"
            :collections="groupCollections ?? []"
            :add-game-href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}`"
        />

        <!-- ================================================== -->
        <!-- BUSCADOR Y FILTROS                                 -->
        <!-- ================================================== -->

        <GameCatalogFilters
            v-if="!groupMode"
            v-model:search="search"
            v-model:show-mobile-filters="showMobileFilters"
            v-model:played-filter="playedFilter"
            v-model:player-count="playerCount"
            v-model:selected-collection-id="selectedCollectionId"
            v-model:duration-limit="durationLimit"
            v-model:difficulty="difficulty"
            v-model:game-mode="gameMode"
            v-model:sort-order="sortOrder"
            :collections="collections"
            :games-count="games.length"
            :filter-status="filterStatus"
            :advanced-filter-count="advancedFilterCount"
            :has-active-filters="hasActiveFilters"
            :has-chips="activeFilterChips.length > 0"
            @apply="applyFilters"
            @schedule-search="scheduleSearch"
            @reveal="revealGames"
            @clear="clearFilters"
        />

        <!-- Filtros activos: cada etiqueta puede quitarse por separado. -->
        <GameFilterChips
            v-if="activeFilterChips.length"
            :chips="activeFilterChips"
            @remove="removeFilter"
        />

        <!-- ================================================== -->
        <!-- JUEGOS                                             -->
        <!-- ================================================== -->

        <div
            v-if="games.length"
            id="games-results"
            tabindex="-1"
            class="grid scroll-mt-4 gap-4 sm:gap-5 @min-[32rem]/games:grid-cols-2 @min-[50rem]/games:grid-cols-3"
        >
            <ProgressiveItem
                v-for="(game, index) in games"
                :key="game.id"
                :list="progressive"
                :item-id="game.id"
                placeholder-class="premium-card min-h-40 rounded-2xl"
            >
                <GameCatalogCard
                    :style="progressive.itemStyle(game.id)"
                    :game="game"
                    :index="index"
                    :return-url="gamesReturnUrl"
                    :cover-broken="
                        !!game.image_url &&
                        brokenCoverUrls.get(game.id) === game.image_url
                    "
                    @link-click="rememberPrivateGame($event, game.id)"
                    @link-start="cancelScheduledFilters"
                    @cover-error="markCoverAsBroken(game)"
                />
            </ProgressiveItem>
        </div>

        <!-- ================================================== -->
        <!-- SIN RESULTADOS                                     -->
        <!-- ================================================== -->

        <EmptyState
            v-else-if="filterStatus === 'idle' && hasActiveFilters"
            id="games-results"
            tabindex="-1"
            class="scroll-mt-4"
            filtered
            :icon="selectedCollectionIsEmpty ? LibraryBig : SearchX"
            :title="
                selectedCollectionIsEmpty
                    ? 'Esta colección está vacía'
                    : 'No hay juegos que coincidan'
            "
            :text="
                selectedCollectionIsEmpty
                    ? 'Puedes volver al listado de todos tus juegos.'
                    : 'Prueba otra búsqueda o cambia alguno de los filtros.'
            "
        >
            <button
                type="button"
                class="premium-outline inline-flex min-h-11 items-center justify-center rounded-xl px-5 text-sm font-bold"
                @click="clearFilters"
            >
                {{
                    selectedCollectionIsEmpty
                        ? 'Ver todos mis juegos'
                        : 'Limpiar filtros'
                }}
            </button>
        </EmptyState>

        <!-- ================================================== -->
        <!-- COLECCIÓN VACÍA                                    -->
        <!-- ================================================== -->

        <EmptyState
            v-else-if="filterStatus === 'idle' && !groupMode"
            id="games-results"
            tabindex="-1"
            class="scroll-mt-4"
            :icon="Gamepad2"
            title="Tu colección está vacía"
            text="Añade los juegos que tenéis. Puedes buscarlos en BoardGameGeek para traer la portada, los jugadores y la duración."
        >
            <Link
                :href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}${selectedCollectionId === null ? '' : `&collection_id=${selectedCollectionId}`}`"
                class="premium-primary inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold"
            >
                <Plus class="size-4" aria-hidden="true" />
                Añadir el primer juego
            </Link>
        </EmptyState>

        <ScrollToTopProgress
            :position-context="gamesPositionContext"
            @position-restored="restorePrivateGame"
            compact-on-mobile
        />
    </div>
</template>
