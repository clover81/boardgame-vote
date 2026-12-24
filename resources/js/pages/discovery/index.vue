<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Bookmark,
    Compass,
    Download,
    RefreshCw,
    Search,
    SlidersHorizontal,
} from '@lucide/vue';
import DiscoveryGameCard from '@/components/discovery/DiscoveryGameCard.vue';
import type { DiscoveryGame } from '@/types/discovery';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface Filters {
    tab: 'discover' | 'saved';
    q: string;
    players: number;
    fit: 'ideal' | 'recommended' | 'allowed';
    min_votes: number;
    rating: number;
    duration: number;
    difficulty: string;
    category: string;
    mechanism: string;
    from_year: number;
    exclude_owned: boolean;
    exclude_shared: boolean;
    sort: string;
}

interface SearchResult {
    bgg_id: number;
    name: string;
    year: number | null;
    thumbnail_url: string | null;
}

const props = defineProps<{
    games: {
        data: DiscoveryGame[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    progress: { total: number; ready: number; saved: number };
    coverage: {
        players: number;
        ideal: number;
        allowed: number;
        plays: number;
    }[];
}>();
const page = usePage();
const filters = ref({ ...props.filters });
const advanced = ref(false);
const filtersOpen = ref(false);
const difficultyLabels: Record<string, string> = {
    light: 'Ligero',
    medium: 'Medio',
    heavy: 'Exigente',
};
const sortLabels: Record<string, string> = {
    fit: 'Afinidad',
    rank: 'Ranking BGG',
    rating: 'Nota BGG',
    newest: 'Novedades',
    priority: 'Prioridad',
};
// Lo aplicado (no lo que se está editando), para que el resumen diga la verdad.
const activeFilters = computed(() => {
    const f = props.filters;
    const fit = fitOptions.find((option) => option.value === f.fit)?.label;

    return [
        f.players ? `${f.players} jugadores${fit ? ` · ${fit}` : ''}` : null,
        f.exclude_owned ? 'Sin los que tengo' : null,
        f.exclude_shared ? 'Sin los de amigos' : null,
        f.min_votes ? `${f.min_votes}+ votos` : null,
        f.rating ? `Nota ${f.rating}+` : null,
        f.duration ? `Hasta ${f.duration} min` : null,
        f.difficulty ? (difficultyLabels[f.difficulty] ?? f.difficulty) : null,
        f.category || null,
        f.mechanism || null,
        f.from_year ? `Desde ${f.from_year}` : null,
    ].filter((part): part is string => part !== null);
});
const filterSummary = computed(() =>
    [
        ...(activeFilters.value.length
            ? activeFilters.value
            : ['Todos los jugadores']),
        `Orden: ${sortLabels[props.filters.sort] ?? props.filters.sort}`,
    ].join(' · '),
);
const fitOptions = [
    { value: 'ideal', label: 'Óptimos' },
    { value: 'recommended', label: 'Recomendados' },
    { value: 'allowed', label: 'Admitidos' },
] as const;
const loadIndex = useForm<{ catalogue: File | null }>({ catalogue: null });
const addGame = useForm({ bgg_id: 0 });
const searchQuery = ref('');
const searchResults = ref<SearchResult[]>([]);
const searchError = ref('');
const searching = ref(false);
const searched = ref(false);
const progressPercent = computed(() =>
    props.progress.total
        ? Math.round((props.progress.ready / props.progress.total) * 100)
        : 0,
);
let controller: AbortController | null = null;
onBeforeUnmount(() => controller?.abort());

const applyFilters = () => {
    router.get(
        '/discover',
        {
            ...filters.value,
            exclude_owned: filters.value.exclude_owned ? 1 : 0,
            exclude_shared: filters.value.exclude_shared ? 1 : 0,
        },
        { preserveScroll: true },
    );
};

const choosePlayers = (players: number) => {
    filters.value.players = players;
    applyFilters();
};

const upload = () => {
    if (!loadIndex.catalogue || loadIndex.processing) return;
    loadIndex
        .transform((data) => ({ ...data, return_to: page.url }))
        .post('/discover/index', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => loadIndex.reset(),
        });
};

const selectFile = (event: Event) => {
    const target = event.target as HTMLInputElement;
    loadIndex.catalogue = target.files?.[0] ?? null;
};

const searchBgg = async () => {
    if (searching.value || searchQuery.value.trim().length < 2) return;
    searching.value = true;
    searchError.value = '';
    searched.value = false;
    searchResults.value = [];
    controller = new AbortController();
    try {
        const response = await fetch(
            '/discover/search?q=' +
                encodeURIComponent(searchQuery.value.trim()),
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
                cache: 'no-store',
            },
        );
        if (!response.ok)
            throw new Error('BGG no está disponible. Inténtalo más tarde.');
        const data = (await response.json()) as { results: SearchResult[] };
        searchResults.value = data.results;
        searched.value = true;
    } catch (error) {
        if (!(error instanceof Error && error.name === 'AbortError'))
            searchError.value =
                'No se ha podido buscar en BGG. Inténtalo más tarde.';
    } finally {
        searching.value = false;
    }
};

const add = (id: number) => {
    if (addGame.processing) return;
    addGame.bgg_id = id;
    addGame.post('/discover/games', { preserveScroll: true });
};
</script>

<template>
    <Head title="Descubrir juegos" />
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-5 sm:px-6 sm:py-7">
        <header class="flex items-center gap-3">
            <span
                class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-brand/10 text-brand dark:text-highlight"
                ><Compass class="size-6"
            /></span>
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">
                    Descubrir juegos
                </h1>
                <p class="text-sm text-muted-foreground">
                    Encuentra tu próxima adquisición.
                </p>
            </div>
        </header>

        <nav
            class="grid grid-cols-2 gap-1 rounded-xl border border-border bg-muted/40 p-1"
            aria-label="Explorador y futuras compras"
        >
            <Link
                href="/discover"
                class="flex min-h-11 items-center justify-center gap-2 rounded-lg text-sm font-semibold"
                :class="
                    filters.tab === 'discover'
                        ? 'bg-card text-brand shadow-sm dark:text-highlight'
                        : 'text-muted-foreground'
                "
                ><Compass class="size-4" /> Explorar</Link
            >
            <Link
                href="/discover?tab=saved"
                class="flex min-h-11 items-center justify-center gap-2 rounded-lg text-sm font-semibold"
                :class="
                    filters.tab === 'saved'
                        ? 'bg-card text-brand shadow-sm dark:text-highlight'
                        : 'text-muted-foreground'
                "
                ><Bookmark class="size-4" /> Futuras compras
                <span class="text-xs">({{ progress.saved }})</span></Link
            >
        </nav>

        <section
            v-if="filters.tab === 'discover'"
            class="rounded-2xl border border-border bg-card p-4 sm:p-5"
        >
            <details>
                <summary class="cursor-pointer font-bold">
                    Cobertura de mi colección
                </summary>
                <p class="mt-2 text-xs text-muted-foreground">
                    Juegos activos e ideales según tus fichas, y partidas
                    propias de los últimos 12 meses. Pulsa una mesa para buscar
                    alternativas.
                </p>
                <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                    <button
                        v-for="row in coverage"
                        :key="row.players"
                        type="button"
                        class="rounded-xl border border-border p-3 text-left hover:bg-muted"
                        :class="
                            filters.players === row.players
                                ? 'border-brand bg-brand/5'
                                : ''
                        "
                        @click="choosePlayers(row.players)"
                    >
                        <p class="text-xs font-semibold">
                            {{ row.players }} jug.
                        </p>
                        <p
                            class="mt-1 text-lg font-bold"
                            :class="
                                row.ideal === 0
                                    ? 'text-muted-foreground'
                                    : 'text-brand dark:text-highlight'
                            "
                        >
                            {{ row.ideal }}
                            <span
                                class="text-xs font-normal text-muted-foreground"
                                >ideales</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ row.allowed }} admitidos
                        </p>
                        <p
                            v-if="row.plays"
                            class="text-xs text-muted-foreground"
                        >
                            {{ row.plays }} partidas
                        </p>
                    </button>
                </div>
            </details>
        </section>

        <!-- Búsqueda siempre a mano; el resto de filtros, plegado con un resumen. -->
        <form
            class="rounded-2xl border border-border bg-card p-4 sm:p-5"
            @submit.prevent="applyFilters"
        >
            <div class="flex items-center gap-2">
                <div class="relative min-w-0 flex-1">
                    <input
                        v-model="filters.q"
                        type="search"
                        enterkeyhint="search"
                        maxlength="100"
                        placeholder="Buscar por nombre"
                        aria-label="Buscar en índice"
                        class="min-h-11 w-full rounded-xl border border-border bg-background pr-11 pl-3 text-sm"
                    />
                    <button
                        type="submit"
                        class="absolute top-1/2 right-1 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground hover:text-foreground"
                        aria-label="Buscar"
                    >
                        <Search class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <button
                    type="button"
                    class="relative flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl border border-border px-3 text-sm font-semibold"
                    :class="
                        filtersOpen
                            ? 'border-brand text-brand dark:text-highlight'
                            : ''
                    "
                    :aria-expanded="filtersOpen"
                    aria-controls="discover-filters"
                    :aria-label="filtersOpen ? 'Ocultar filtros' : 'Filtros'"
                    @click="filtersOpen = !filtersOpen"
                >
                    <SlidersHorizontal class="size-4" aria-hidden="true" />
                    Filtros
                </button>
            </div>
            <p class="mt-2 text-xs text-muted-foreground">
                {{ filterSummary }}
            </p>

            <div
                v-show="filtersOpen"
                id="discover-filters"
                class="mt-4 space-y-4 border-t border-border pt-4"
            >
                <h2 class="font-bold">Número de jugadores</h2>
                <div
                    class="flex flex-wrap gap-1.5"
                    role="group"
                    aria-label="Número de jugadores"
                >
                    <button
                        v-for="n in [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]"
                        :key="n"
                        type="button"
                        class="min-h-11 min-w-11 rounded-lg border px-2.5 text-sm font-semibold"
                        :class="
                            filters.players === n
                                ? 'border-brand bg-brand text-white'
                                : 'border-border bg-background text-foreground'
                        "
                        :aria-pressed="filters.players === n"
                        @click="choosePlayers(n)"
                    >
                        {{ n || 'Todos' }}
                    </button>
                    <select
                        v-if="filters.players > 10"
                        v-model.number="filters.players"
                        class="min-h-11 rounded-lg border border-border bg-background px-2 text-sm"
                        aria-label="Más jugadores"
                        @change="applyFilters"
                    >
                        <option v-for="n in 10" :key="n" :value="n + 10">
                            {{ n + 10 }}
                        </option>
                    </select>
                    <button
                        v-else
                        type="button"
                        class="min-h-11 min-w-11 rounded-lg border border-border px-2 text-sm font-semibold"
                        @click="choosePlayers(11)"
                    >
                        11+
                    </button>
                </div>
                <div
                    v-if="filters.players"
                    class="flex flex-wrap gap-1 rounded-xl bg-muted/50 p-1"
                    role="group"
                    aria-label="Afinidad de jugadores"
                >
                    <button
                        v-for="option in fitOptions"
                        :key="option.value"
                        class="min-h-11 min-w-max flex-1 rounded-lg px-2 text-xs font-semibold sm:text-sm"
                        type="button"
                        :class="
                            filters.fit === option.value
                                ? 'bg-card text-brand shadow-sm dark:text-highlight'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="filters.fit === option.value"
                        @click="
                            filters.fit = option.value;
                            applyFilters();
                        "
                    >
                        {{ option.label }}
                    </button>
                </div>
                <label
                    class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 py-2 text-sm"
                >
                    <input
                        v-model="filters.exclude_owned"
                        type="checkbox"
                        class="size-5 shrink-0 accent-brand"
                    />
                    Ocultar los que tengo
                </label>
                <label
                    class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 py-2 text-sm"
                >
                    <input
                        v-model="filters.exclude_shared"
                        type="checkbox"
                        class="size-5 shrink-0 accent-brand"
                    />
                    Ocultar los juegos que ya están en colecciones públicas de
                    amigos
                </label>
                <button
                    type="button"
                    class="flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-3 text-sm font-semibold"
                    :aria-expanded="advanced"
                    @click="advanced = !advanced"
                >
                    <SlidersHorizontal class="size-4" aria-hidden="true" /> Más
                    filtros
                </button>
                <div
                    v-if="advanced"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3"
                >
                    <label class="text-xs font-semibold"
                        >Votos mínimos
                        <select
                            v-model.number="filters.min_votes"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        >
                            <option :value="0">Sin mínimo</option>
                            <option
                                v-for="n in [10, 20, 50, 100]"
                                :key="n"
                                :value="n"
                            >
                                {{ n }}
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold"
                        >Nota BGG mínima
                        <select
                            v-model.number="filters.rating"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        >
                            <option :value="0">Cualquiera</option>
                            <option
                                v-for="n in [6, 7, 7.5, 8, 8.5, 9]"
                                :key="n"
                                :value="n"
                            >
                                {{ n }}
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold"
                        >Duración máxima
                        <select
                            v-model.number="filters.duration"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        >
                            <option :value="0">Cualquiera</option>
                            <option
                                v-for="n in [30, 60, 90, 120, 180, 240]"
                                :key="n"
                                :value="n"
                            >
                                {{ n }} min
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold"
                        >Complejidad
                        <select
                            v-model="filters.difficulty"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        >
                            <option value="">Cualquiera</option>
                            <option value="light">Ligero</option>
                            <option value="medium">Medio</option>
                            <option value="heavy">Exigente</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold"
                        >Categoría (BGG)
                        <input
                            v-model="filters.category"
                            maxlength="100"
                            placeholder="Economic"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        />
                    </label>
                    <label class="text-xs font-semibold"
                        >Mecánica (BGG)
                        <input
                            v-model="filters.mechanism"
                            maxlength="100"
                            placeholder="Drafting"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        />
                    </label>
                    <label class="text-xs font-semibold"
                        >Desde el año
                        <input
                            v-model.number="filters.from_year"
                            type="number"
                            min="0"
                            max="3000"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        />
                    </label>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-xs font-semibold"
                        >Orden
                        <select
                            v-model="filters.sort"
                            class="rounded-lg border border-border bg-background px-2 py-2 text-sm"
                        >
                            <option value="fit">Afinidad</option>
                            <option value="rank">Ranking BGG</option>
                            <option value="rating">Nota BGG</option>
                            <option value="newest">Novedades</option>
                            <option
                                v-if="filters.tab === 'saved'"
                                value="priority"
                            >
                                Prioridad
                            </option>
                        </select>
                    </label>
                    <button
                        class="min-h-11 rounded-xl bg-brand px-4 text-sm font-bold text-white"
                        type="submit"
                    >
                        Aplicar filtros
                    </button>
                </div>
            </div>
        </form>

        <section aria-label="Resultados">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h2 class="font-bold">
                    {{ games.total.toLocaleString('es-ES') }}
                    {{ games.total === 1 ? 'juego' : 'juegos' }}
                </h2>
                <span
                    v-if="filters.players && filters.fit !== 'allowed'"
                    class="text-xs text-muted-foreground"
                    >Votaciones de BGG · {{ filters.players }} jugadores</span
                >
            </div>
            <div
                v-if="games.data.length"
                class="grid gap-3 md:grid-cols-2 xl:grid-cols-3"
            >
                <DiscoveryGameCard
                    v-for="game in games.data"
                    :key="game.bgg_id"
                    :game="game"
                    :players="props.filters.players"
                />
            </div>
            <div
                v-else
                class="rounded-2xl border border-dashed border-border p-8 text-center"
            >
                <Compass class="mx-auto mb-2 size-8 text-muted-foreground" />
                <h3 class="font-bold">
                    {{
                        filters.tab === 'saved'
                            ? 'No hay compras que coincidan'
                            : 'No hay juegos con estos filtros'
                    }}
                </h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        progress.ready < progress.total
                            ? 'El índice todavía se está completando. También puedes buscar cualquier título directamente en BGG.'
                            : 'Prueba otros filtros o busca un título directamente en BGG.'
                    }}
                </p>
                <Link
                    :href="
                        filters.tab === 'saved'
                            ? '/discover?tab=saved'
                            : '/discover?players=0'
                    "
                    class="mt-3 inline-block text-sm font-semibold text-brand dark:text-highlight"
                    >Ver todos</Link
                >
            </div>
            <nav
                v-if="games.last_page > 1"
                class="mt-5 flex items-center justify-between gap-3"
                aria-label="Paginación"
            >
                <Link
                    v-if="games.prev_page_url"
                    :href="games.prev_page_url"
                    class="rounded-lg border border-border px-4 py-2 text-sm font-semibold"
                    >Anterior</Link
                ><span v-else />
                <span class="text-xs text-muted-foreground"
                    >{{ games.current_page }} de {{ games.last_page }}</span
                >
                <Link
                    v-if="games.next_page_url"
                    :href="games.next_page_url"
                    class="rounded-lg border border-border px-4 py-2 text-sm font-semibold"
                    >Siguiente</Link
                ><span v-else />
            </nav>
        </section>

        <section class="rounded-2xl border border-border bg-card p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold">Catálogo de BoardGameGeek</h2>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ progress.ready.toLocaleString('es-ES') }} de
                        {{ progress.total.toLocaleString('es-ES') }} fichas
                        completas
                    </p>
                </div>
                <button
                    type="button"
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-border text-muted-foreground hover:text-foreground"
                    aria-label="Actualizar progreso"
                    @click="router.reload({ only: ['games', 'progress'] })"
                >
                    <RefreshCw class="size-4" />
                </button>
            </div>
            <div
                v-if="progress.total"
                class="mt-3 h-2 overflow-hidden rounded-full bg-muted"
            >
                <div
                    class="h-full rounded-full bg-brand transition-all"
                    :style="{ width: progressPercent + '%' }"
                />
            </div>
            <p
                v-if="progress.total && progress.ready < progress.total"
                class="mt-2 text-xs text-muted-foreground"
            >
                Clover va completando las fichas en segundo plano. Los filtros
                de jugadores solo muestran datos ya disponibles.
            </p>
            <details class="mt-3" :open="progress.total === 0 || undefined">
                <summary
                    class="cursor-pointer text-sm font-semibold text-brand dark:text-highlight"
                >
                    {{
                        progress.total
                            ? 'Actualizar índice BGG'
                            : 'Cargar el índice de BGG'
                    }}
                </summary>
                <p class="mt-2 text-sm text-muted-foreground">
                    Descarga el archivo oficial con tu cuenta de BGG y
                    selecciónalo aquí. Importaremos hasta los 5.000 primeros del
                    ranking, sin añadirlos a tu colección.
                </p>
                <a
                    href="https://boardgamegeek.com/data_dumps/bg_ranks"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-3 inline-flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm font-semibold"
                    ><Download class="size-4" /> Descargar índice oficial</a
                >
                <form class="mt-3 space-y-2" @submit.prevent="upload">
                    <label
                        class="block text-xs font-semibold"
                        for="discovery-index-file"
                        >Archivo ZIP o CSV</label
                    >
                    <input
                        id="discovery-index-file"
                        type="file"
                        accept=".zip,.csv"
                        class="block w-full text-sm file:mr-2 file:rounded-lg file:border-0 file:bg-muted file:px-3 file:py-2 file:text-sm"
                        @change="selectFile"
                    />
                    <p
                        v-if="loadIndex.errors.catalogue"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ loadIndex.errors.catalogue }}
                    </p>
                    <button
                        :disabled="!loadIndex.catalogue || loadIndex.processing"
                        class="rounded-lg bg-brand px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
                        type="submit"
                    >
                        {{
                            loadIndex.processing
                                ? 'Importando…'
                                : 'Cargar índice'
                        }}
                    </button>
                </form>
            </details>
        </section>

        <section
            class="space-y-3 rounded-2xl border border-border bg-card p-4 sm:p-5"
        >
            <h2 class="font-bold">Buscar en todo BGG</h2>
            <p class="text-xs text-muted-foreground">
                Añade al explorador cualquier juego que no esté en el índice.
            </p>
            <form class="flex gap-2" @submit.prevent="searchBgg">
                <input
                    v-model="searchQuery"
                    maxlength="100"
                    class="min-h-10 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm"
                    aria-label="Nombre del juego en BGG"
                    placeholder="Nombre del juego"
                />
                <button
                    type="submit"
                    :disabled="searching || searchQuery.trim().length < 2"
                    class="rounded-xl bg-brand px-4 text-sm font-bold text-white disabled:opacity-50"
                >
                    {{ searching ? 'Buscando…' : 'Buscar' }}
                </button>
            </form>
            <p
                v-if="searchError || addGame.errors.bgg_id"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ searchError || addGame.errors.bgg_id }}
            </p>
            <p
                v-if="searched && !searchResults.length"
                class="text-sm text-muted-foreground"
            >
                BGG no ha encontrado juegos con ese nombre.
            </p>
            <div
                v-for="result in searchResults"
                :key="result.bgg_id"
                class="flex items-center gap-3 rounded-xl border border-border p-3"
            >
                <img
                    v-if="result.thumbnail_url"
                    :src="result.thumbnail_url"
                    alt=""
                    loading="lazy"
                    class="size-10 rounded object-contain"
                />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">{{ result.name }}</p>
                    <p v-if="result.year" class="text-xs text-muted-foreground">
                        {{ result.year }}
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="addGame.processing"
                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-brand dark:text-highlight"
                    @click="add(result.bgg_id)"
                >
                    {{
                        addGame.processing && addGame.bgg_id === result.bgg_id
                            ? 'Añadiendo…'
                            : 'Explorar'
                    }}
                </button>
            </div>
        </section>
        <p class="text-center text-xs text-muted-foreground">
            Datos y votaciones de
            <a
                href="https://boardgamegeek.com"
                target="_blank"
                rel="noopener noreferrer"
                class="underline"
                >BoardGameGeek</a
            >. La afinidad es una clasificación de Clover; la nota de BGG es
            general.
        </p>
        <ScrollToTopProgress />
    </div>
</template>
