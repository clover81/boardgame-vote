<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RefreshCw, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import {
    lastPlayedLabel,
    preventSearchSubmit,
    recentFirst,
} from '@/lib/play-form';
import { gameSearchTerms, matchesGameName } from '@/lib/search-text';
import type { PlayFormGame } from '@/types/play-form';

const gameId = defineModel<number | null>('gameId', { required: true });

const props = defineProps<{
    games: PlayFormGame[];
    error?: string;
}>();

const gameSearch = ref('');
const searchTerms = computed(() => gameSearchTerms(gameSearch.value));

const matchingGamesCount = computed(
    () =>
        props.games.filter((game) =>
            matchesGameName(game.name, searchTerms.value),
        ).length,
);

// Sin buscar, los últimos jugados van arriba; al buscar, orden alfabético.
const ordered = computed(() => {
    if (searchTerms.value.length) {
        return { recent: [] as PlayFormGame[], rest: props.games };
    }

    return recentFirst(props.games);
});
const recentIds = computed(
    () => new Set(ordered.value.recent.map((game) => game.id)),
);

const searchableGames = computed(() =>
    [...ordered.value.recent, ...ordered.value.rest].filter(
        (game) =>
            game.id === Number(gameId.value) ||
            matchesGameName(game.name, searchTerms.value),
    ),
);

// Mostrar primero unas pocas fichas: la colección puede tener cientos de juegos.
// Si ya hay un juego elegido, mantenerlo visible aunque no esté entre los primeros.
const visibleGameLimit = ref(24);
watch(gameSearch, () => {
    visibleGameLimit.value = 24;
});

const visibleGames = computed(() => {
    const firstGames = searchableGames.value.slice(0, visibleGameLimit.value);
    const selected = props.games.find(
        (game) => game.id === Number(gameId.value),
    );

    return selected && !firstGames.some((game) => game.id === selected.id)
        ? [selected, ...firstGames]
        : firstGames;
});

const selectedGame = computed(
    () => props.games.find((game) => game.id === Number(gameId.value)) ?? null,
);

// Con un juego elegido, la lista se pliega a esa ficha para llegar antes a
// «¿Quién jugó?»; «Cambiar juego» la vuelve a abrir.
const browsing = ref(selectedGame.value === null);
const collapsed = computed(
    () => selectedGame.value !== null && !browsing.value,
);
watch(selectedGame, (game) => {
    if (game === null) browsing.value = true;
});

// Dos grupos con título solo si hay recientes que enseñar.
const gameGroups = computed(() => {
    if (collapsed.value && selectedGame.value) {
        return [{ title: null, games: [selectedGame.value] }];
    }

    const recent = visibleGames.value.filter((game) =>
        recentIds.value.has(game.id),
    );
    const rest = visibleGames.value.filter(
        (game) => !recentIds.value.has(game.id),
    );

    if (!recent.length) return [{ title: null, games: rest }];

    return [
        { title: 'Jugados hace poco', games: recent },
        { title: 'Todos los juegos', games: rest },
    ].filter((group) => group.games.length);
});

const gameResults = ref<HTMLDivElement | null>(null);

const showMoreGames = async () => {
    const visibleIds = new Set(visibleGames.value.map((game) => game.id));
    visibleGameLimit.value += 24;

    const firstNewGame = visibleGames.value.find(
        (game) => !visibleIds.has(game.id),
    );
    if (!firstNewGame) return;

    await nextTick();
    gameResults.value
        ?.querySelector<HTMLInputElement>(
            `input[data-game-id="${firstNewGame.id}"]`,
        )
        ?.focus();
};

const brokenCoverIds = ref<number[]>([]);
const markCoverAsBroken = (id: number) => {
    if (!brokenCoverIds.value.includes(id)) {
        brokenCoverIds.value.push(id);
    }
};

// Pulsar de nuevo el mismo juego elimina la selección.
// Al cambiar de juego, la página limpia la expansión anterior.
const toggleGame = async (id: number): Promise<void> => {
    // gameId no cambia hasta que la página lo recibe: decide con el valor nuevo.
    const next = Number(gameId.value) === id ? null : id;
    gameId.value = next;

    if (next === null) return;

    browsing.value = false;
    gameSearch.value = '';
    // La ficha elegida se vuelve a pintar plegada: conserva el foco en ella.
    await nextTick();
    gameResults.value
        ?.querySelector<HTMLInputElement>(`input[data-game-id="${id}"]`)
        ?.focus();
};

const searchInput = ref<HTMLInputElement | null>(null);
const changeGame = async (): Promise<void> => {
    browsing.value = true;
    await nextTick();
    searchInput.value?.focus();
};
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-6">
        <h2 class="text-xl font-bold">¿A qué jugasteis?</h2>

        <p
            v-if="games.length && !collapsed"
            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
        >
            Busca y selecciona el juego base.
        </p>

        <div v-if="games.length && !collapsed" class="mt-3 sm:mt-5">
            <label
                for="manual-game-search"
                class="block text-sm font-semibold text-zinc-700 max-sm:sr-only dark:text-zinc-200"
            >
                Buscar juego
            </label>
            <div class="relative sm:mt-2">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-zinc-500 dark:text-zinc-400"
                    aria-hidden="true"
                />
                <input
                    id="manual-game-search"
                    ref="searchInput"
                    v-model="gameSearch"
                    @keydown.enter="preventSearchSubmit"
                    type="search"
                    autocomplete="off"
                    placeholder="Buscar juego…"
                    class="premium-control min-h-11 w-full min-w-0 rounded-xl py-3 pr-3 pl-9"
                />
            </div>
            <p
                class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                aria-live="polite"
            >
                {{
                    gameSearch.trim()
                        ? matchingGamesCount + ' juegos encontrados'
                        : games.length + ' juegos disponibles'
                }}
            </p>
        </div>

        <div v-else-if="!games.length" class="mt-3">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Necesitas un juego activo en una de tus colecciones para
                registrar la partida.
            </p>
            <Link
                href="/games"
                class="mt-1 inline-flex min-h-11 items-center rounded text-sm font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-highlight-ink"
            >
                Ir a Mis juegos
            </Link>
        </div>

        <div v-if="games.length" ref="gameResults" class="mt-4 space-y-4">
            <div
                v-for="group in gameGroups"
                :key="group.title ?? 'todos'"
                role="group"
                :aria-label="group.title ?? undefined"
            >
                <h3
                    v-if="group.title"
                    aria-hidden="true"
                    class="mb-2 text-xs font-bold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    {{ group.title }}
                </h3>
                <div class="grid gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-3">
                    <label
                        v-for="game in group.games"
                        :key="game.id"
                        class="group min-w-0 cursor-pointer"
                    >
                        <input
                            :checked="Number(gameId) === game.id"
                            type="checkbox"
                            :value="game.id"
                            :data-game-id="game.id"
                            @change="toggleGame(game.id)"
                            class="peer sr-only"
                        />

                        <div
                            class="flex h-full min-w-0 items-center gap-3 rounded-2xl border-2 border-zinc-200 bg-white p-1.5 shadow-sm transition-[transform,border-color,box-shadow,background-color] duration-200 group-hover:-translate-y-0.5 group-hover:border-violet-500 group-hover:shadow-[0_12px_26px_rgba(82,0,255,0.14)] peer-checked:border-brand peer-checked:bg-violet-50 peer-checked:ring-2 peer-checked:ring-brand/30 peer-focus-visible:ring-4 peer-focus-visible:ring-violet-400/40 motion-reduce:transform-none motion-reduce:transition-none sm:p-3 dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-violet-950/30"
                        >
                            <span
                                class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-0.5 sm:h-28 sm:w-20 sm:rounded-xl sm:p-1.5 dark:bg-zinc-800"
                            >
                                <img
                                    v-if="
                                        game.image_url &&
                                        !brokenCoverIds.includes(game.id)
                                    "
                                    :src="game.image_url"
                                    :alt="`Portada de ${game.name}`"
                                    loading="lazy"
                                    class="h-full w-full object-contain transition-transform duration-200 group-hover:scale-105 motion-reduce:transition-none"
                                    @error="markCoverAsBroken(game.id)"
                                />
                                <span
                                    v-else
                                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    <PlayingCardsFanIcon
                                        class="inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 sm:mr-1 dark:text-violet-300"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only sm:not-sr-only"
                                        >Sin portada</span
                                    >
                                </span>
                            </span>

                            <span class="min-w-0 flex-1">
                                <span
                                    class="block leading-snug font-bold break-words text-zinc-900 dark:text-zinc-100"
                                >
                                    {{ game.name }}
                                </span>
                                <span
                                    v-if="lastPlayedLabel(game)"
                                    class="block text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    {{ lastPlayedLabel(game) }}
                                </span>
                                <span
                                    v-if="Number(gameId) === game.id"
                                    class="mt-1 inline-flex rounded-full bg-brand px-2.5 py-0.5 text-xs font-bold text-white sm:mt-2 sm:py-1"
                                >
                                    ✓ Seleccionado
                                </span>
                            </span>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <button
            v-if="collapsed"
            type="button"
            class="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-300 px-4 py-2 text-sm font-bold text-brand-ink transition hover:border-brand hover:bg-violet-50 focus-visible:ring-4 focus-visible:ring-violet-400/30 focus-visible:outline-none dark:border-violet-600 dark:text-violet-300 dark:hover:bg-violet-950/30"
            @click="changeGame"
        >
            <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
            Cambiar juego
        </button>

        <p
            v-if="!collapsed && gameSearch.trim() && matchingGamesCount === 0"
            class="mt-4 text-sm text-zinc-500 dark:text-zinc-400"
        >
            {{
                gameId === null
                    ? 'No se encontraron juegos con esa búsqueda.'
                    : 'No se encontraron juegos con esa búsqueda. Tu selección se mantiene.'
            }}
        </p>

        <button
            v-if="!collapsed && searchableGames.length > visibleGameLimit"
            type="button"
            class="mt-4 w-full rounded-xl border border-violet-300 px-4 py-3 text-sm font-bold text-brand-ink transition hover:border-brand hover:bg-violet-50 focus-visible:ring-4 focus-visible:ring-violet-400/30 focus-visible:outline-none dark:border-violet-600 dark:text-violet-300 dark:hover:bg-violet-950/30"
            @click="showMoreGames"
        >
            Mostrar más juegos ({{
                Math.min(visibleGameLimit, searchableGames.length)
            }}
            de {{ searchableGames.length }})
        </button>

        <InputError :message="error" />
    </section>
</template>
