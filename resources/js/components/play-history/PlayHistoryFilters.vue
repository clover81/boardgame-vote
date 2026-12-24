<script setup lang="ts">
import { Search, SlidersHorizontal } from '@lucide/vue';
import type {
    PlayHistoryGame,
    PlayHistoryPlayer,
    PlayHistorySort,
} from '@/types/play-history';

const search = defineModel<string>('search', { required: true });
const gameId = defineModel<number | null>('gameId', { required: true });
const playerId = defineModel<number | null>('playerId', { required: true });
const sort = defineModel<PlayHistorySort>('sort', { required: true });
const expanded = defineModel<boolean>('expanded', { required: true });

defineProps<{
    games: PlayHistoryGame[];
    players: PlayHistoryPlayer[];
    visible: { first: number; last: number; pages: number };
    filteredCount: number;
    total: number;
    hasActiveFilters: boolean;
    hasSecondaryFilters: boolean;
}>();

const emit = defineEmits<{
    clear: [];
}>();
</script>

<template>
    <section class="premium-panel mb-4 rounded-2xl p-3 sm:mb-6 sm:p-5">
        <!-- BUSCAR -->

        <!-- En móvil, el buscador y el botón de filtros comparten fila. -->
        <div class="flex items-end gap-2">
            <div class="min-w-0 flex-1">
                <label
                    for="history-search"
                    class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                >
                    Buscar
                </label>

                <div class="relative sm:mt-2">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-zinc-500 dark:text-zinc-400"
                        aria-hidden="true"
                    />
                    <input
                        id="history-search"
                        v-model="search"
                        type="search"
                        class="premium-control min-h-11 w-full rounded-xl py-2.5 pr-3 pl-9"
                        placeholder="Juego, jugador…"
                    />
                </div>
            </div>

            <!-- Los filtros secundarios no ocupan espacio al entrar. -->
            <button
                type="button"
                class="premium-secondary inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-bold @min-[38rem]/history:hidden"
                :aria-expanded="expanded"
                :aria-label="expanded ? 'Ocultar filtros' : 'Más filtros'"
                aria-controls="history-advanced-filters"
                @click="expanded = !expanded"
            >
                <SlidersHorizontal class="size-4 shrink-0" aria-hidden="true" />
                Filtros
                <span
                    v-if="hasSecondaryFilters"
                    class="size-2 rounded-full bg-brand"
                    aria-hidden="true"
                />
                <span v-if="hasSecondaryFilters" class="sr-only"
                    >(activos)</span
                >
            </button>
        </div>

        <div
            id="history-advanced-filters"
            class="mt-3 gap-3 @min-[38rem]/history:grid @min-[38rem]/history:grid-cols-3"
            :class="expanded ? 'grid' : 'hidden'"
        >
            <!-- JUEGO -->

            <div>
                <label
                    for="history-game"
                    class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                >
                    Juego
                </label>

                <select
                    id="history-game"
                    v-model="gameId"
                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                >
                    <option :value="null">Todos los juegos</option>

                    <option
                        v-for="game in games"
                        :key="game.id"
                        :value="game.id"
                    >
                        {{ game.name }}
                    </option>
                </select>
            </div>

            <!-- JUGADOR -->

            <div>
                <label
                    for="history-player"
                    class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                >
                    Jugador
                </label>

                <select
                    id="history-player"
                    v-model="playerId"
                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                >
                    <option :value="null">Todos los jugadores</option>

                    <option
                        v-for="player in players"
                        :key="player.id"
                        :value="player.id"
                    >
                        {{ player.name }}
                    </option>
                </select>
            </div>

            <!-- ORDEN -->

            <div>
                <label
                    for="history-sort"
                    class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                >
                    Orden
                </label>

                <select
                    id="history-sort"
                    v-model="sort"
                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                >
                    <option value="newest">Más recientes</option>

                    <option value="oldest">Más antiguas</option>
                </select>
            </div>
        </div>

        <!-- RESULTADOS -->

        <div
            class="premium-divider mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t pt-2 sm:mt-5 sm:pt-4"
        >
            <p
                aria-live="polite"
                class="text-sm text-zinc-500 dark:text-zinc-400"
            >
                <template v-if="visible.pages > 1">
                    {{ visible.first }}–{{ visible.last }} de&nbsp;</template
                >
                <strong class="text-zinc-900 dark:text-zinc-100">{{
                    filteredCount
                }}</strong
                >&nbsp;{{ filteredCount === 1 ? 'partida' : 'partidas' }}
                <template v-if="filteredCount !== total">
                    ({{ total }} en total)
                </template>
            </p>

            <button
                v-if="hasActiveFilters"
                type="button"
                class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                @click="emit('clear')"
            >
                Limpiar filtros
            </button>
        </div>
    </section>
</template>
