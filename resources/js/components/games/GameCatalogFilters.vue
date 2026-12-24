<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Search, SlidersHorizontal } from '@lucide/vue';
import { sortLabels } from '@/lib/game-catalog';
import type { CatalogCollectionOption } from '@/types/games';

defineProps<{
    collections: CatalogCollectionOption[];
    gamesCount: number;
    filterStatus: 'idle' | 'pending' | 'failed';
    advancedFilterCount: number;
    hasActiveFilters: boolean;
    hasChips: boolean;
}>();

const search = defineModel<string>('search', { required: true });
const showMobileFilters = defineModel<boolean>('showMobileFilters', {
    required: true,
});
const playedFilter = defineModel<'yes' | 'no' | ''>('playedFilter', {
    required: true,
});
const playerCount = defineModel<number | ''>('playerCount', { required: true });
const selectedCollectionId = defineModel<number | null>(
    'selectedCollectionId',
    { required: true },
);
const durationLimit = defineModel<number | ''>('durationLimit', {
    required: true,
});
const difficulty = defineModel<'' | 'light' | 'medium' | 'heavy'>(
    'difficulty',
    { required: true },
);
const gameMode = defineModel<string>('gameMode', { required: true });
const sortOrder = defineModel<string>('sortOrder', { required: true });

const emit = defineEmits<{
    apply: [];
    scheduleSearch: [event: Event];
    reveal: [];
    clear: [];
}>();

const playerOptions = Array.from({ length: 20 }, (_, index) => index + 1);

// «Reintentar» desaparece al pulsarlo: el foco pasa al estado del listado,
// que anuncia la carga y el resultado, en vez de perderse.
const statusText = ref<HTMLParagraphElement | null>(null);
const retry = async () => {
    emit('apply');
    await nextTick();
    statusText.value?.focus();
};
</script>

<template>
    <form
        class="premium-panel mt-4 rounded-2xl p-3 sm:mt-5 sm:p-5"
        :class="hasChips ? 'mb-3' : 'mb-6'"
        @submit.prevent="emit('apply')"
    >
        <div
            class="grid gap-x-4 gap-y-2.5 @min-[40rem]/games:grid-cols-2 @min-[50rem]/games:grid-cols-3"
        >
            <!-- En móvil, el buscador y el botón de filtros comparten fila. -->
            <div class="flex items-end gap-2 @min-[40rem]/games:contents">
                <div class="min-w-0 flex-1">
                    <label
                        for="game-search"
                        class="text-sm font-bold @max-[40rem]/games:sr-only"
                        >Buscar juego</label
                    >
                    <div class="relative @min-[40rem]/games:mt-1.5">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-zinc-500 dark:text-zinc-400"
                            aria-hidden="true"
                        />
                        <input
                            id="game-search"
                            v-model="search"
                            type="search"
                            @input="emit('scheduleSearch', $event)"
                            placeholder="Nombre o temática"
                            class="premium-control min-h-11 w-full rounded-xl py-2.5 pr-3 pl-9"
                        />
                    </div>
                </div>
                <button
                    type="button"
                    class="premium-secondary inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-bold @min-[40rem]/games:hidden"
                    :aria-expanded="showMobileFilters"
                    aria-controls="game-advanced-filters"
                    @click="showMobileFilters = !showMobileFilters"
                >
                    <SlidersHorizontal
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    Filtros
                    <span
                        v-if="advancedFilterCount"
                        class="rounded-full bg-brand px-1.5 text-xs text-white"
                        >{{ advancedFilterCount }}</span
                    >
                </button>
            </div>
            <div
                id="game-advanced-filters"
                :class="
                    showMobileFilters
                        ? 'contents'
                        : 'hidden @min-[40rem]/games:contents'
                "
            >
                <div class="min-w-0">
                    <label for="game-played-filter" class="text-sm font-bold">
                        Partidas registradas
                    </label>
                    <select
                        id="game-played-filter"
                        v-model="playedFilter"
                        @change="emit('apply')"
                        class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Todos los juegos</option>
                        <option value="yes">Ya jugados</option>
                        <option value="no">Sin partidas registradas</option>
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="game-player-count" class="text-sm font-bold"
                        >Jugadores ideales</label
                    >
                    <select
                        id="game-player-count"
                        v-model.number="playerCount"
                        @change="emit('apply')"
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
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                        Solo juegos recomendados para ese número de jugadores.
                    </p>
                </div>
                <div class="min-w-0">
                    <label for="games-collection" class="text-sm font-bold"
                        >Colección</label
                    >
                    <select
                        id="games-collection"
                        v-model="selectedCollectionId"
                        @change="emit('apply')"
                        class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option :value="null">Todas las colecciones</option>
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
                    <label for="games-duration" class="text-sm font-bold"
                        >Tiempo disponible</label
                    >
                    <select
                        id="games-duration"
                        v-model.number="durationLimit"
                        @change="emit('apply')"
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
                    <label for="games-difficulty" class="text-sm font-bold"
                        >Dificultad</label
                    >
                    <select
                        id="games-difficulty"
                        v-model="difficulty"
                        @change="emit('apply')"
                        class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Cualquier dificultad</option>
                        <option value="light">Ligero (hasta 2)</option>
                        <option value="medium">Medio (más de 2 a 3)</option>
                        <option value="heavy">Exigente (más de 3)</option>
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="game-mode-filter" class="text-sm font-bold"
                        >Tipo de juego</label
                    >
                    <select
                        id="game-mode-filter"
                        v-model="gameMode"
                        @change="emit('apply')"
                        class="premium-control mt-1.5 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Todos los tipos</option>
                        <option value="competitive">Competitivo</option>
                        <option value="cooperative">Cooperativo</option>
                        <option value="semi_cooperative">
                            Semicooperativo
                        </option>
                        <option value="solo">Solitario</option>
                        <option value="unclassified">Sin clasificar</option>
                    </select>
                </div>
            </div>
        </div>

        <button
            v-if="showMobileFilters"
            type="button"
            class="premium-primary mt-3 flex min-h-11 w-full items-center justify-center rounded-xl px-4 py-2.5 text-sm font-bold @min-[40rem]/games:hidden"
            :disabled="filterStatus !== 'idle' && !gamesCount"
            @click="emit('reveal')"
        >
            <template v-if="filterStatus === 'idle'">
                Ver {{ gamesCount }}
                {{ gamesCount === 1 ? 'juego' : 'juegos' }}
            </template>
            <template v-else>Ver juegos</template>
            <span aria-hidden="true">↓</span>
        </button>

        <div
            class="premium-divider mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t pt-2.5"
        >
            <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2">
                <p
                    ref="statusText"
                    tabindex="-1"
                    class="text-sm text-zinc-500 dark:text-zinc-400"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <template v-if="filterStatus === 'pending'">
                        Actualizando juegos…
                    </template>
                    <template v-else-if="filterStatus === 'idle'">
                        <strong class="text-zinc-900 dark:text-zinc-100">{{
                            gamesCount
                        }}</strong>
                        {{ gamesCount === 1 ? 'juego' : 'juegos' }}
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
                        <template v-if="gamesCount">
                            Sigues viendo los resultados anteriores.
                        </template>
                    </p>
                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        @click="retry"
                    >
                        Reintentar
                    </button>
                </div>
            </div>
            <div
                class="flex flex-wrap items-center justify-end gap-x-3 gap-y-1"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <label
                        for="game-sort"
                        class="text-sm font-semibold text-zinc-700 dark:text-zinc-300"
                        >Ordenar</label
                    >
                    <select
                        id="game-sort"
                        v-model="sortOrder"
                        class="premium-control min-h-11 max-w-[11rem] min-w-0 rounded-xl px-3 py-2 text-sm font-semibold"
                        @change="emit('apply')"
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

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                    @click="emit('clear')"
                >
                    Limpiar filtros
                </button>
            </div>
        </div>
    </form>
</template>
