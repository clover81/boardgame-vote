<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { Gamepad2 } from '@lucide/vue';
import GameModeIcons from '@/components/GameModeIcons.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { HourglassCog, UsersRound, BrainCog } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import { formatCatalogPlaytime } from '@/lib/catalog-playtime';
import { useListFilters } from '@/composables/useListFilters';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';

interface Collection {
    id: number;
    name: string;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;

    game_mode: string | null;
    game_modes: string[];

    short_description: string | null;

    bgg_id: number | null;

    ideal_player_counts: number[];

    collections: Collection[];

    total_plays: number;
    last_played_at: string | null;
}

interface CollectionOption extends Collection {
    is_default: boolean;

    games_count: number;
}

const props = defineProps<{
    games: Game[];

    collections: CollectionOption[];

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

    guestOnly?: boolean;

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
const playerOptions = Array.from({ length: 20 }, (_, index) => index + 1);

const brokenCoverUrls = ref(new Map<number, string>());

const markCoverAsBroken = (game: Game) => {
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

const gameModeLabels: Record<string, string> = {
    competitive: 'Competitivo',
    cooperative: 'Cooperativo',
    semi_cooperative: 'Semicooperativo',
    solo: 'Solitario',
    unclassified: 'Sin clasificar',
};

const visibleGameModes = (game: Game): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [];

const sortLabels: Record<string, string> = {
    name: 'Nombre (A–Z)',
    name_desc: 'Nombre (Z–A)',
    recent: 'Últimos jugados',
    most_played: 'Más jugados',
};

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

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'Nunca';
    }

    return new Date(`${date}T12:00:00`).toLocaleDateString('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <Head title="Mi colección" />

    <AppLayout>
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
                kicker="Ludoteca · Clover"
                :icon="Gamepad2"
            />

            <div
                class="mt-3 flex flex-col gap-3 @min-[40rem]/games:flex-row @min-[40rem]/games:items-center @min-[40rem]/games:justify-between"
            >
                <div
                    v-if="!groupMode"
                    class="grid gap-2 @min-[40rem]/games:flex @min-[40rem]/games:flex-wrap"
                    :class="guestOnly ? 'grid-cols-1' : 'grid-cols-2'"
                >
                    <!-- Sin votaciones ni jugadores propios, crear una votación no lleva a nada. -->
                    <Link
                        v-if="!guestOnly"
                        :href="`/polls/create?back=${encodeURIComponent(gamesReturnUrl)}${selectedCollectionId === null ? '' : `&collection_id=${selectedCollectionId}`}`"
                        @start="cancelScheduledFilters"
                        class="premium-secondary inline-flex min-h-11 min-w-0 items-center justify-center gap-2 rounded-xl px-2.5 py-2 text-center text-sm font-bold sm:min-h-12 sm:px-4 sm:text-base"
                    >
                        <RollingDicesIcon
                            class="size-5 shrink-0 sm:size-7"
                            aria-hidden="true"
                        />
                        <span>Nueva votación</span>
                    </Link>

                    <Link
                        :href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}${selectedCollectionId === null ? '' : `&collection_id=${selectedCollectionId}`}`"
                        @start="cancelScheduledFilters"
                        class="premium-primary inline-flex min-h-11 min-w-0 items-center justify-center rounded-xl px-2.5 py-2 text-center text-sm font-bold sm:min-h-12 sm:px-5 sm:text-base"
                    >
                        + Añadir juego
                    </Link>
                </div>
            </div>

            <!-- Juegos del grupo: el amigo sin juegos propios va directo a ellos. -->
            <section
                v-if="groupMode"
                class="mt-4"
                aria-label="Colecciones del grupo"
            >
                <ul class="space-y-3">
                    <li
                        v-for="collection in groupCollections"
                        :key="collection.id"
                        class="premium-card rounded-2xl p-4"
                    >
                        <p
                            class="premium-heading text-lg font-bold wrap-anywhere"
                        >
                            {{ collection.name }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            De {{ collection.owner_name }} ·
                            {{ collection.games_count }}
                            {{
                                collection.games_count === 1
                                    ? 'juego'
                                    : 'juegos'
                            }}
                        </p>
                        <Link
                            :href="`/friends/collections/${collection.id}`"
                            class="premium-primary mt-3 flex min-h-11 w-full items-center justify-center rounded-xl px-4 text-sm font-bold"
                        >
                            Ver juegos
                        </Link>
                    </li>
                </ul>
                <p
                    class="mt-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
                >
                    <span>¿Tienes juegos propios?</span>
                    <Link
                        :href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}`"
                        class="-my-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink dark:text-highlight-ink"
                    >
                        + Añadir juego
                    </Link>
                </p>
            </section>

            <!-- ================================================== -->
            <!-- BUSCADOR Y FILTROS                                 -->
            <!-- ================================================== -->

            <form
                v-if="!groupMode"
                class="premium-panel mt-4 rounded-2xl p-3.5 sm:mt-5 sm:p-5"
                :class="activeFilterChips.length ? 'mb-3' : 'mb-6'"
                @submit.prevent="applyFilters"
            >
                <div
                    class="grid gap-x-4 gap-y-2.5 @min-[40rem]/games:grid-cols-2 @min-[50rem]/games:grid-cols-3"
                >
                    <div class="min-w-0">
                        <label for="game-search" class="text-sm font-bold"
                            >Buscar juego</label
                        >
                        <input
                            id="game-search"
                            v-model="search"
                            type="search"
                            @input="scheduleSearch"
                            placeholder="Nombre o temática"
                            class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                        />
                    </div>
                    <button
                        type="button"
                        class="premium-secondary min-h-11 rounded-xl px-4 py-2 text-sm font-bold @min-[40rem]/games:hidden"
                        :aria-expanded="showMobileFilters"
                        aria-controls="game-advanced-filters"
                        @click="showMobileFilters = !showMobileFilters"
                    >
                        Filtros
                        <span v-if="advancedFilterCount"
                            >({{ advancedFilterCount }})</span
                        >
                        <span aria-hidden="true">{{
                            showMobileFilters ? ' −' : ' +'
                        }}</span>
                    </button>
                    <div
                        id="game-advanced-filters"
                        :class="
                            showMobileFilters
                                ? 'contents'
                                : 'hidden @min-[40rem]/games:contents'
                        "
                    >
                        <div class="min-w-0">
                            <label
                                for="game-played-filter"
                                class="text-sm font-bold"
                            >
                                Partidas registradas
                            </label>
                            <select
                                id="game-played-filter"
                                v-model="playedFilter"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Todos los juegos</option>
                                <option value="yes">Ya jugados</option>
                                <option value="no">
                                    Sin partidas registradas
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="game-player-count"
                                class="text-sm font-bold"
                                >Jugadores ideales</label
                            >
                            <select
                                id="game-player-count"
                                v-model.number="playerCount"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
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
                            <p
                                class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                Solo juegos recomendados para ese número de
                                jugadores.
                            </p>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="games-collection"
                                class="text-sm font-bold"
                                >Colección</label
                            >
                            <select
                                id="games-collection"
                                v-model="selectedCollectionId"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option :value="null">
                                    Todas las colecciones
                                </option>
                                <option
                                    v-for="collection in collections"
                                    :key="collection.id"
                                    :value="collection.id"
                                >
                                    {{ collection.name }}
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="games-duration"
                                class="text-sm font-bold"
                                >Tiempo disponible</label
                            >
                            <select
                                id="games-duration"
                                v-model.number="durationLimit"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Cualquier duración</option>
                                <option :value="30">Hasta 30 minutos</option>
                                <option :value="60">Hasta 1 hora</option>
                                <option :value="90">Hasta 1 h 30 min</option>
                                <option :value="120">Hasta 2 horas</option>
                                <option :value="180">Hasta 3 horas</option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="games-difficulty"
                                class="text-sm font-bold"
                                >Dificultad</label
                            >
                            <select
                                id="games-difficulty"
                                v-model="difficulty"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Cualquier dificultad</option>
                                <option value="light">Ligero (hasta 2)</option>
                                <option value="medium">
                                    Medio (más de 2 a 3)
                                </option>
                                <option value="heavy">
                                    Exigente (más de 3)
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="game-mode-filter"
                                class="text-sm font-bold"
                                >Tipo de juego</label
                            >
                            <select
                                id="game-mode-filter"
                                v-model="gameMode"
                                @change="applyFilters"
                                class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                            >
                                <option value="">Todos los tipos</option>
                                <option value="competitive">Competitivo</option>
                                <option value="cooperative">Cooperativo</option>
                                <option value="semi_cooperative">
                                    Semicooperativo
                                </option>
                                <option value="solo">Solitario</option>
                                <option value="unclassified">
                                    Sin clasificar
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                <button
                    v-if="showMobileFilters"
                    type="button"
                    class="premium-primary mt-3 flex min-h-11 w-full items-center justify-center rounded-xl px-4 py-2.5 text-sm font-bold @min-[40rem]/games:hidden"
                    :disabled="filterStatus !== 'idle' && !games.length"
                    @click="revealGames"
                >
                    <template v-if="filterStatus === 'idle'">
                        Ver {{ games.length }}
                        {{ games.length === 1 ? 'juego' : 'juegos' }}
                    </template>
                    <template v-else>Ver juegos</template>
                    <span aria-hidden="true">↓</span>
                </button>

                <div
                    class="premium-divider mt-3 flex flex-wrap items-center justify-between gap-2 border-t pt-3"
                >
                    <div
                        class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2"
                    >
                        <p
                            class="text-sm text-zinc-500 dark:text-zinc-400"
                            aria-live="polite"
                            aria-atomic="true"
                        >
                            <template v-if="filterStatus === 'pending'">
                                Actualizando juegos…
                            </template>
                            <template v-else-if="filterStatus === 'idle'">
                                Mostrando
                                <strong
                                    class="text-zinc-900 dark:text-zinc-100"
                                    >{{ games.length }}</strong
                                >
                                {{ games.length === 1 ? 'juego' : 'juegos' }}
                            </template>
                        </p>
                        <div
                            v-if="filterStatus === 'failed'"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1"
                        >
                            <p
                                role="alert"
                                class="text-sm text-red-700 dark:text-red-300"
                            >
                                No se han podido actualizar los juegos.
                                <template v-if="games.length">
                                    Sigues viendo los resultados anteriores.
                                </template>
                            </p>
                            <button
                                type="button"
                                class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                                @click="applyFilters"
                            >
                                Reintentar
                            </button>
                        </div>
                        <div class="flex min-w-0 items-center gap-2">
                            <label
                                for="game-sort"
                                class="text-sm font-semibold text-zinc-700 dark:text-zinc-300"
                                >Ordenar</label
                            >
                            <select
                                id="game-sort"
                                v-model="sortOrder"
                                class="premium-control min-h-11 max-w-[12rem] min-w-0 rounded-xl px-3 py-2 text-sm font-semibold"
                                @change="applyFilters"
                            >
                                <option
                                    v-for="(label, value) in sortLabels"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            @click="clearFilters"
                        >
                            Limpiar filtros
                        </button>
                    </div>
                </div>
            </form>

            <!-- Filtros activos: cada etiqueta puede quitarse por separado. -->
            <div
                v-if="activeFilterChips.length"
                class="mb-6 flex flex-wrap items-center gap-2"
                aria-label="Filtros aplicados"
            >
                <span
                    class="mr-1 text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                    >Filtros aplicados:</span
                >
                <button
                    v-for="chip in activeFilterChips"
                    :key="chip.key"
                    type="button"
                    :aria-label="`Quitar filtro ${chip.label}`"
                    class="inline-flex max-w-full items-center gap-2 rounded-full border border-violet-200 bg-violet-100 px-3 py-2 text-xs font-bold text-violet-800 transition hover:bg-violet-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-violet-700/50 dark:bg-violet-950/60 dark:text-violet-200 dark:hover:bg-violet-900/80"
                    @click="removeFilter(chip.key, $event)"
                >
                    <span class="min-w-0 text-left wrap-anywhere">{{
                        chip.label
                    }}</span>
                    <span aria-hidden="true">×</span>
                </button>
            </div>

            <!-- ================================================== -->
            <!-- JUEGOS                                             -->
            <!-- ================================================== -->

            <div
                v-if="games.length"
                id="games-results"
                tabindex="-1"
                class="grid scroll-mt-4 gap-4 sm:gap-5 @min-[32rem]/games:grid-cols-2 @min-[50rem]/games:grid-cols-3"
            >
                <article
                    v-for="(game, index) in games"
                    :key="game.id"
                    class="premium-card group flex h-full flex-wrap overflow-hidden rounded-2xl @min-[32rem]/games:flex-col @min-[32rem]/games:flex-nowrap"
                >
                    <!-- PORTADA -->

                    <Link
                        :id="`private-game-card-link-${game.id}`"
                        :href="`/games/${game.id}?back=${encodeURIComponent(gamesReturnUrl)}`"
                        @click="rememberPrivateGame($event, game.id)"
                        @start="cancelScheduledFilters"
                        :aria-label="`Ver ficha de ${game.name}`"
                        class="m-3 mr-0 block w-24 shrink-0 self-start overflow-hidden rounded-xl @min-[32rem]/games:m-0 @min-[32rem]/games:w-auto @min-[32rem]/games:self-auto @min-[32rem]/games:rounded-none"
                    >
                        <!-- En móvil, miniatura junto a los datos; en pantallas anchas, portada arriba. -->
                        <div
                            class="premium-cover aspect-square overflow-hidden @min-[32rem]/games:aspect-[5/4]"
                        >
                            <img
                                v-if="
                                    game.image_url &&
                                    brokenCoverUrls.get(game.id) !==
                                        game.image_url
                                "
                                :src="game.image_url"
                                @error="markCoverAsBroken(game)"
                                :alt="game.name"
                                class="h-full w-full object-contain p-1 @min-[32rem]/games:p-2"
                                :loading="index === 0 ? 'eager' : 'lazy'"
                                :fetchpriority="index === 0 ? 'high' : 'auto'"
                                decoding="async"
                            />

                            <div
                                v-else
                                class="flex h-full items-center justify-center p-1 text-center text-xs text-zinc-400 @min-[32rem]/games:text-sm"
                            >
                                Sin portada
                            </div>
                        </div>
                    </Link>

                    <!-- En móvil: nombre y etiquetas junto a la portada; el resto, a lo ancho debajo. -->
                    <div
                        class="flex min-w-0 flex-1 flex-col p-3 pb-0 sm:p-5 sm:pb-0 @min-[32rem]/games:flex-none @min-[32rem]/games:p-3.5 @min-[32rem]/games:pb-0"
                    >
                        <!-- NOMBRE -->

                        <div
                            class="flex items-start justify-between gap-2 sm:min-h-[3.5rem]"
                        >
                            <Link
                                :href="`/games/${game.id}?back=${encodeURIComponent(gamesReturnUrl)}`"
                                @click="rememberPrivateGame($event, game.id)"
                                @start="cancelScheduledFilters"
                                class="min-w-0"
                            >
                                <h2
                                    class="premium-card-title line-clamp-2 text-base leading-snug font-black @min-[32rem]/games:text-lg"
                                    :title="game.name"
                                >
                                    {{ game.name }}
                                </h2>
                            </Link>

                            <span
                                v-if="game.bgg_id"
                                class="premium-pill shrink-0 rounded-full px-2 py-1 text-xs font-semibold"
                            >
                                BGG
                            </span>
                        </div>

                        <!-- MODALIDADES -->

                        <div class="mt-2.5 flex flex-wrap gap-1.5 sm:mt-3">
                            <span
                                v-for="mode in visibleGameModes(game)"
                                :key="mode"
                                class="premium-mode rounded-full px-2.5 py-1 text-xs font-bold"
                                :data-mode="mode"
                            >
                                <GameModeIcons
                                    :modes="[mode]"
                                    tone="current"
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                                />
                                {{ gameModeLabels[mode] ?? mode }}
                            </span>

                            <span
                                v-if="visibleGameModes(game).length === 0"
                                class="premium-mode rounded-full px-2.5 py-1 text-xs font-bold"
                            >
                                {{
                                    game.max_players === 1
                                        ? 'Solitario'
                                        : 'Sin clasificar'
                                }}
                            </span>

                            <!-- Colecciones, en la misma fila que las modalidades. -->
                            <span
                                v-for="collection in game.collections"
                                :key="collection.id"
                                class="premium-pill max-w-full rounded-full px-2.5 py-1 text-xs font-semibold wrap-anywhere"
                            >
                                {{ collection.name }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="flex basis-full flex-col px-3 pb-3 sm:px-5 sm:pb-5 @min-[32rem]/games:flex-1 @min-[32rem]/games:basis-auto @min-[32rem]/games:px-3.5 @min-[32rem]/games:pb-3.5"
                    >
                        <!-- DATOS -->

                        <div
                            class="premium-metadata mt-3 flex flex-wrap gap-x-3 gap-y-2 text-sm sm:mt-4 sm:gap-x-4"
                        >
                            <span>
                                <UsersRound
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                    :stroke-width="2.2"
                                    role="img"
                                    aria-label="Jugadores"
                                />
                                {{
                                    game.min_players === game.max_players
                                        ? game.min_players
                                        : `${game.min_players}–${game.max_players}`
                                }}
                            </span>

                            <span
                                v-if="
                                    game.min_playtime !== null ||
                                    game.max_playtime !== null
                                "
                            >
                                <HourglassCog
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                                    :stroke-width="2.2"
                                    role="img"
                                    aria-label="Duración"
                                />
                                {{ formatCatalogPlaytime(game) }}
                            </span>

                            <span
                                v-if="game.complexity !== null"
                                class="inline-flex items-center gap-1.5"
                            >
                                <BrainCog
                                    class="size-[18px] shrink-0 text-pink-400 dark:text-pink-300"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                Dificultad
                                {{
                                    Number(game.complexity).toLocaleString(
                                        'es-ES',
                                        {
                                            minimumFractionDigits: 1,
                                            maximumFractionDigits: 1,
                                        },
                                    )
                                }}/5
                            </span>
                        </div>

                        <!-- IDEALES -->

                        <div
                            v-if="game.ideal_player_counts.length"
                            class="mt-3 flex flex-wrap gap-1.5 sm:mt-4"
                        >
                            <span
                                v-for="number in game.ideal_player_counts"
                                :key="number"
                                class="premium-ideal rounded-full px-2.5 py-1 text-xs font-black"
                            >
                                Ideal {{ number }}
                            </span>
                        </div>

                        <!-- HISTORIAL -->

                        <div
                            class="premium-divider mt-3 flex min-h-9 items-center gap-2 border-t pt-2.5 sm:mt-4 sm:min-h-10 sm:pt-3"
                        >
                            <p
                                v-if="game.total_plays === 0"
                                class="min-w-0 flex-1 text-xs font-medium text-zinc-500 dark:text-zinc-400"
                            >
                                Sin partidas registradas
                            </p>

                            <div
                                v-else
                                class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-0.5 text-sm @min-[32rem]/games:justify-between"
                            >
                                <p
                                    class="font-bold text-brand-ink dark:text-highlight-ink"
                                >
                                    <PlayingCardsFanIcon
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                                        aria-hidden="true"
                                    />
                                    {{ game.total_plays }}
                                    {{
                                        game.total_plays === 1
                                            ? 'partida'
                                            : 'partidas'
                                    }}
                                </p>

                                <p
                                    class="text-xs text-zinc-500 sm:text-sm dark:text-zinc-400"
                                >
                                    Última:
                                    {{ formatDate(game.last_played_at) }}
                                </p>
                            </div>

                            <!-- En móvil, editar va en esta fila para no añadir otra. -->
                            <Link
                                :href="`/games/${game.id}/edit?back=${encodeURIComponent(gamesReturnUrl)}`"
                                @click="rememberPrivateGame($event, game.id)"
                                @start="cancelScheduledFilters"
                                class="premium-outline -my-1 inline-flex size-10 shrink-0 items-center justify-center rounded-xl @min-[32rem]/games:hidden"
                                :aria-label="`Editar ${game.name}`"
                                title="Editar"
                            >
                                <PencilSparklesIcon
                                    class="size-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>

                        <!-- ACCIONES -->

                        <div
                            class="mt-auto hidden justify-end gap-2 pt-3 sm:pt-5 @min-[32rem]/games:flex"
                        >
                            <!-- En móvil la portada y el título ya abren la ficha. -->
                            <Link
                                :href="`/games/${game.id}?back=${encodeURIComponent(gamesReturnUrl)}`"
                                @click="rememberPrivateGame($event, game.id)"
                                @start="cancelScheduledFilters"
                                class="premium-primary hidden min-h-11 flex-1 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold @min-[32rem]/games:flex"
                            >
                                Ver ficha
                            </Link>

                            <Link
                                :href="`/games/${game.id}/edit?back=${encodeURIComponent(gamesReturnUrl)}`"
                                @click="rememberPrivateGame($event, game.id)"
                                @start="cancelScheduledFilters"
                                class="premium-outline flex min-h-10 items-center justify-center rounded-xl px-4 py-2 text-center text-sm font-bold @min-[32rem]/games:min-h-11 @min-[32rem]/games:flex-1 @min-[32rem]/games:px-3 @min-[32rem]/games:py-2.5"
                                :aria-label="`Editar ${game.name}`"
                            >
                                <span
                                    class="inline-flex items-center justify-center gap-1.5"
                                    ><PencilSparklesIcon
                                        class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                    />Editar</span
                                >
                            </Link>
                        </div>
                    </div>
                </article>
            </div>

            <!-- ================================================== -->
            <!-- SIN RESULTADOS                                     -->
            <!-- ================================================== -->

            <div
                v-else-if="filterStatus === 'idle' && hasActiveFilters"
                id="games-results"
                tabindex="-1"
                class="scroll-mt-4 rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-black text-zinc-900 dark:text-zinc-100">
                    {{
                        selectedCollectionIsEmpty
                            ? 'Esta colección está vacía'
                            : 'No hay juegos que coincidan'
                    }}
                </p>

                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{
                        selectedCollectionIsEmpty
                            ? 'Puedes volver al listado de todos tus juegos.'
                            : 'Prueba otra búsqueda o cambia alguno de los filtros.'
                    }}
                </p>

                <button
                    type="button"
                    class="mt-4 min-h-11 rounded-xl px-4 font-bold text-brand-ink hover:bg-violet-50 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/40 dark:focus-visible:outline-highlight"
                    @click="clearFilters"
                >
                    {{
                        selectedCollectionIsEmpty
                            ? 'Ver todos mis juegos'
                            : 'Limpiar filtros'
                    }}
                </button>
            </div>

            <!-- ================================================== -->
            <!-- COLECCIÓN VACÍA                                    -->
            <!-- ================================================== -->

            <div
                v-else-if="filterStatus === 'idle' && !groupMode"
                id="games-results"
                tabindex="-1"
                class="scroll-mt-4 rounded-2xl border border-dashed border-zinc-300 px-5 py-8 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-black text-zinc-900 dark:text-zinc-100">
                    Tu colección está vacía
                </p>
                <p
                    class="mx-auto mt-2 max-w-sm text-sm leading-6 text-zinc-600 dark:text-zinc-400"
                >
                    Añade los juegos que tenéis. Puedes buscarlos en
                    BoardGameGeek para traer la portada, los jugadores y la
                    duración.
                </p>
                <Link
                    :href="`/games/create?back=${encodeURIComponent(gamesReturnUrl)}${selectedCollectionId === null ? '' : `&collection_id=${selectedCollectionId}`}`"
                    class="premium-primary mt-5 inline-flex min-h-11 items-center justify-center rounded-xl px-5 text-sm font-bold"
                >
                    + Añadir el primer juego
                </Link>
            </div>

            <ScrollToTopProgress
                :position-context="gamesPositionContext"
                @position-restored="restorePrivateGame"
                compact-on-mobile
            />
        </div>
    </AppLayout>
</template>
