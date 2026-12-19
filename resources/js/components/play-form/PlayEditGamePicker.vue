<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { preventSearchSubmit } from '@/lib/play-form';
import { gameSearchTerms, matchesGameName } from '@/lib/search-text';
import type { PlayFormGame } from '@/types/play-form';

const gameId = defineModel<number>('gameId', { required: true });

const props = defineProps<{
    games: PlayFormGame[];
    selectedGame: PlayFormGame | null;
    // Juego guardado en la partida.
    currentGameId: number;
    error?: string;
}>();

// Mostrar solo el juego actual hasta que se solicite cambiarlo.
const isGamePickerOpen = ref(
    !props.games.some((game) => game.id === props.currentGameId),
);
const gameSearch = ref('');
const gameSearchInput = ref<HTMLInputElement | null>(null);
const gamePickerButton = ref<HTMLButtonElement | null>(null);

const toggleGamePicker = async (event: MouseEvent) => {
    isGamePickerOpen.value = !isGamePickerOpen.value;

    if (isGamePickerOpen.value && event.detail === 0) {
        await nextTick();
        gameSearchInput.value?.focus();
    }
};

const visibleGameLimit = ref(12);
const failedGameImages = ref<Record<number, boolean>>({});

const matchingGames = computed(() => {
    const terms = gameSearchTerms(gameSearch.value);
    const matches = props.games.filter((game) =>
        matchesGameName(game.name, terms),
    );

    // El juego de la partida permanece visible al abrir el selector.
    return matches.sort(
        (a, b) => Number(b.id === gameId.value) - Number(a.id === gameId.value),
    );
});
const displayedGames = computed(() =>
    matchingGames.value.slice(0, visibleGameLimit.value),
);
const gameResults = ref<HTMLDivElement | null>(null);

const showMoreGames = async () => {
    const visibleIds = new Set(displayedGames.value.map((game) => game.id));
    visibleGameLimit.value += 12;

    const firstNewGame = displayedGames.value.find(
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

watch(gameSearch, () => {
    visibleGameLimit.value = 12;
});

const finishGameSelection = async () => {
    isGamePickerOpen.value = false;
    gameSearch.value = '';
    visibleGameLimit.value = 12;
    await nextTick();
    gamePickerButton.value?.focus();
};
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-5">
        <!-- Selector compacto de juego para edicion -->
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold">Juego de la partida</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    Conserva el juego actual o elige otro si te equivocaste.
                </p>
            </div>
            <button
                ref="gamePickerButton"
                type="button"
                :aria-expanded="isGamePickerOpen"
                aria-controls="edit-play-game-picker"
                class="rounded-xl border border-brand px-4 py-2 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none dark:text-highlight-ink dark:hover:bg-violet-950/30"
                @click="toggleGamePicker"
            >
                {{ isGamePickerOpen ? 'Ocultar buscador' : 'Cambiar juego' }}
            </button>
        </div>

        <div
            v-if="selectedGame"
            class="mt-4 flex min-w-0 items-center gap-4 rounded-2xl border border-violet-400/50 bg-violet-50/60 p-3 dark:bg-violet-950/20"
        >
            <div
                class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800"
            >
                <img
                    v-if="
                        selectedGame.image_url &&
                        !failedGameImages[selectedGame.id]
                    "
                    :src="selectedGame.image_url"
                    :alt="`Portada de ${selectedGame.name}`"
                    loading="lazy"
                    class="h-full w-full object-contain"
                    @error="failedGameImages[selectedGame.id] = true"
                />
                <span
                    v-else
                    class="px-1 text-center text-xs text-zinc-500 dark:text-zinc-400"
                    >Sin portada</span
                >
            </div>
            <div class="min-w-0 flex-1">
                <p
                    class="mb-1 text-xs font-bold tracking-wide text-violet-600 uppercase dark:text-highlight-ink"
                >
                    Juego seleccionado
                </p>
                <p class="text-lg leading-snug font-bold break-words">
                    {{ selectedGame.name }}
                </p>
            </div>
        </div>
        <p v-else class="mt-3 text-sm text-amber-700 dark:text-amber-300">
            Este juego ya no está disponible en tus colecciones. Selecciona
            otro.
        </p>

        <div
            v-if="isGamePickerOpen"
            id="edit-play-game-picker"
            class="mt-5 border-t border-zinc-200 pt-5 dark:border-zinc-800"
        >
            <label for="edit-play-game-search" class="block text-sm font-bold">
                Buscar juego en tu colección
            </label>
            <input
                id="edit-play-game-search"
                ref="gameSearchInput"
                v-model="gameSearch"
                @keydown.enter="preventSearchSubmit"
                type="search"
                autocomplete="off"
                placeholder="Escribe el nombre del juego..."
                class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3"
            />
            <p
                class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                aria-live="polite"
            >
                {{ matchingGames.length }}
                {{
                    matchingGames.length === 1
                        ? 'juego encontrado'
                        : 'juegos encontrados'
                }}
            </p>

            <div
                ref="gameResults"
                class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
            >
                <label
                    v-for="game in displayedGames"
                    :key="game.id"
                    class="group relative cursor-pointer"
                >
                    <input
                        v-model="gameId"
                        type="radio"
                        :value="game.id"
                        :data-game-id="game.id"
                        class="peer sr-only"
                        @change="finishGameSelection"
                    />
                    <span
                        class="flex h-full min-w-0 items-center gap-3 rounded-xl border border-zinc-200 bg-white p-2.5 transition-all duration-200 peer-checked:border-brand peer-checked:ring-2 peer-checked:ring-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:outline-none hover:-translate-y-0.5 hover:border-violet-500 hover:shadow-[0_6px_20px_rgba(82,0,255,0.12)] motion-reduce:transition-none dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <span
                            class="flex h-20 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800"
                        >
                            <img
                                v-if="
                                    game.image_url && !failedGameImages[game.id]
                                "
                                :src="game.image_url"
                                :alt="`Portada de ${game.name}`"
                                loading="lazy"
                                class="h-full w-full object-contain"
                                @error="failedGameImages[game.id] = true"
                            />
                            <span
                                v-else
                                class="text-center text-[10px] text-zinc-500 dark:text-zinc-400"
                                >Sin portada</span
                            >
                        </span>
                        <span
                            class="min-w-0 text-sm leading-snug font-semibold break-words"
                            >{{ game.name }}</span
                        >
                    </span>
                </label>
            </div>

            <p
                v-if="matchingGames.length === 0"
                class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
            >
                {{
                    selectedGame
                        ? 'No hay coincidencias. El juego seleccionado se mantiene.'
                        : 'No hay coincidencias.'
                }}
            </p>
            <button
                v-if="matchingGames.length > displayedGames.length"
                type="button"
                class="mt-4 w-full rounded-xl border border-violet-500 px-4 py-3 text-sm font-bold text-violet-700 transition hover:bg-violet-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none dark:text-violet-300 dark:hover:bg-violet-950/30"
                @click="showMoreGames"
            >
                Mostrar más juegos ({{
                    matchingGames.length - displayedGames.length
                }}
                restantes)
            </button>
        </div>

        <InputError :message="error" />
    </section>
</template>
