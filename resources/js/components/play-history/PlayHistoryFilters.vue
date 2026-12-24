<script setup lang="ts">
import { SlidersHorizontal } from '@lucide/vue';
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

        <div>
            <label
                for="history-search"
                class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
            >
                Buscar
            </label>

            <input
                id="history-search"
                v-model="search"
                type="search"
                class="premium-control min-h-11 w-full rounded-xl px-3 py-2.5 sm:mt-2"
                placeholder="Buscar juego, jugador, nota…"
            />
        </div>

        <!-- En móvil, los filtros secundarios no ocupan espacio al entrar. -->
        <button
            type="button"
            class="premium-secondary mt-2 inline-flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold @min-[38rem]/history:hidden"
            :aria-expanded="expanded"
            aria-controls="history-advanced-filters"
            @click="expanded = !expanded"
        >
            <SlidersHorizontal class="size-4 shrink-0" aria-hidden="true" />
            {{ expanded ? 'Ocultar filtros' : 'Más filtros' }}
            <span v-if="hasSecondaryFilters" class="text-xs">(activos)</span>
        </button>

        <div
            id="history-advanced-filters"
            class="mt-4 gap-3 @min-[38rem]/history:grid @min-[38rem]/history:grid-cols-3"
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
            class="premium-divider mt-3 flex flex-wrap items-center justify-between gap-2 border-t pt-2 sm:mt-5 sm:pt-4"
        >
            <p
                aria-live="polite"
                class="text-sm text-zinc-500 dark:text-zinc-400"
            >
                <template v-if="visible.pages > 1">
                    {{ visible.first }}–{{ visible.last }} de&nbsp;</template
                >
                <template v-else>Mostrando&nbsp;</template>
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
