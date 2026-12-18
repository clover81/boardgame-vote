<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';

import { gameSearchTerms, matchesGameName } from '@/lib/search-text';
import type { PollAvailableGame } from '@/types/poll';

type SearchContext = 'current' | 'expanded' | null;

const props = defineProps<{
    open: boolean;
    availableGames: PollAvailableGame[];
    /** Quién ha propuesto cada juego, por id de juego. */
    gameSuggestions: Record<number, string[]>;
    participantsCount: number;
    /** Al llegar desde las propuestas de la quedada, empieza filtrado. */
    startWithSuggestions: boolean;
    addingCandidateId: number | null;
    /** La página está recargando: no se puede añadir todavía. */
    busy: boolean;
}>();

const emit = defineEmits<{ add: [gameId: number] }>();

const query = ref('');
const context = ref<SearchContext>(null);
const suggestedOnly = ref(props.startWithSuggestions);
const searchLabel = ref<HTMLLabelElement | null>(null);
const results = ref<HTMLElement | null>(null);

const hasSuggestions = computed(() =>
    props.availableGames.some((game) => props.gameSuggestions[game.id]?.length),
);
const expandedGroupSize = computed(() => props.participantsCount + 1);

const labelText = computed(() => {
    const currentSize = props.participantsCount;
    if (context.value === 'expanded') {
        return `Juegos para ${currentSize} y ${expandedGroupSize.value} jugadores`;
    }
    if (context.value === 'current') {
        return `Juegos para ${currentSize} jugadores`;
    }
    return 'Buscar un juego de las colecciones de esta votación';
});

const searchTerms = computed(() => gameSearchTerms(query.value));
const hasSearch = computed(() => searchTerms.value.length > 0);
const canSearch = computed(() => {
    const terms = searchTerms.value;
    if (!hasSearch.value) {
        return suggestedOnly.value || context.value !== null;
    }

    return terms.join('').length >= 2 || /^\p{N}$/u.test(terms[0]);
});

const matchingGames = computed(() => {
    if (!canSearch.value) return [];

    return props.availableGames.filter((game) => {
        if (suggestedOnly.value && !props.gameSuggestions[game.id]?.length)
            return false;
        if (
            context.value === 'expanded' &&
            (game.min_players > props.participantsCount ||
                game.max_players < expandedGroupSize.value)
        )
            return false;

        return matchesGameName(game.name, searchTerms.value);
    });
});

const pageSize = 12;
const limit = ref(pageSize);
const visibleGames = computed(() => matchingGames.value.slice(0, limit.value));
const remaining = computed(
    () => matchingGames.value.length - visibleGames.value.length,
);

watch([searchTerms, suggestedOnly, context], () => {
    limit.value = pageSize;
});

const showMore = async () => {
    const nextGame = matchingGames.value[limit.value];
    if (!nextGame) return;

    limit.value += pageSize;
    await nextTick();
    results.value
        ?.querySelector<HTMLButtonElement>(
            `[data-candidate-id="${nextGame.id}"]`,
        )
        ?.focus();
};

defineExpose({
    /** Si se está mostrando solo lo propuesto en la quedada. */
    isSuggestedOnly: () => suggestedOnly.value,
    /** Vacía la búsqueda y vuelve a buscar en todas las colecciones. */
    reset: (nextContext: SearchContext = null) => {
        query.value = '';
        context.value = nextContext;
    },
    /** Solo cambia el filtro de jugadores; conserva lo escrito. */
    setContext: (nextContext: SearchContext) => {
        context.value = nextContext;
    },
    focus: () => searchLabel.value?.focus(),
});
</script>

<template>
    <div
        v-if="open"
        class="mt-4 rounded-2xl border border-violet-300 bg-violet-50/60 p-4 dark:border-violet-900 dark:bg-violet-950/20"
    >
        <label
            ref="searchLabel"
            for="candidate-search"
            tabindex="-1"
            class="block scroll-mt-20 text-sm font-bold"
        >
            {{ labelText }}
        </label>
        <button
            v-if="context === 'expanded'"
            type="button"
            class="min-h-11 text-sm font-semibold text-brand-ink underline underline-offset-2 dark:text-highlight-ink"
            @click="context = null"
        >
            Quitar filtro de jugadores
        </button>
        <input
            id="candidate-search"
            v-model="query"
            type="search"
            autocomplete="off"
            placeholder="Escribe el nombre del juego…"
            class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-3 py-3 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
        />
        <label
            v-if="hasSuggestions || startWithSuggestions || suggestedOnly"
            class="mt-1 inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-bold"
        >
            <input
                v-model="suggestedOnly"
                type="checkbox"
                class="size-4 accent-brand"
            />
            Solo juegos sugeridos
        </label>
        <div
            ref="results"
            class="mt-3 max-h-56 space-y-2 overflow-y-auto sm:max-h-80"
        >
            <p
                v-if="!canSearch"
                class="text-sm text-zinc-500 dark:text-zinc-400"
            >
                Escribe dos caracteres o un número para buscar un juego.
            </p>
            <div
                v-for="game in visibleGames"
                :key="game.id"
                class="flex items-center justify-between gap-3 rounded-xl bg-white p-2 dark:bg-zinc-900"
            >
                <div class="min-w-0 text-sm font-semibold">
                    <span class="wrap-anywhere">{{ game.name }}</span>
                    <p
                        v-if="gameSuggestions[game.id]?.length"
                        class="mt-1 text-xs wrap-anywhere text-violet-800 dark:text-violet-200"
                    >
                        Propuesto por
                        {{ gameSuggestions[game.id].join(', ') }}
                    </p>
                    <p
                        v-if="!game.in_poll_collections"
                        class="mt-1 text-xs text-zinc-600 dark:text-zinc-400"
                    >
                        Al añadirlo se incluirá también su colección.
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="addingCandidateId !== null || busy"
                    class="shrink-0 rounded-lg bg-brand px-3 py-2 text-xs font-bold text-white disabled:opacity-50"
                    :aria-label="`Añadir ${game.name}`"
                    :data-candidate-id="game.id"
                    @click="emit('add', game.id)"
                >
                    {{
                        addingCandidateId === game.id ? 'Añadiendo…' : 'Añadir'
                    }}
                </button>
            </div>
            <p
                v-if="canSearch && !matchingGames.length"
                class="text-sm text-zinc-500 dark:text-zinc-400"
            >
                <template v-if="suggestedOnly && !hasSearch">
                    No quedan propuestas para añadir con los jugadores actuales.
                </template>
                <template v-else-if="context && !hasSearch">
                    No hay más juegos compatibles en las colecciones de esta
                    votación.
                </template>
                <template v-else
                    >No hay juegos disponibles con esa búsqueda.</template
                >
            </p>
        </div>
        <button
            v-if="remaining > 0"
            type="button"
            :disabled="busy || addingCandidateId !== null"
            class="premium-outline mt-3 min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
            @click="showMore"
        >
            Mostrar más juegos ({{ remaining }})
        </button>
        <p class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">
            ¿Todavía no tienes el juego en tu colección?
            <a
                href="/games/create"
                target="_blank"
                rel="noopener noreferrer"
                class="font-bold text-brand-ink underline dark:text-highlight-ink"
            >
                Añadir juego a la colección
            </a>
            Después recarga esta votación para incluirlo, si pertenece a sus
            colecciones.
        </p>
    </div>
</template>
