<script setup lang="ts">
import { nextTick, ref } from 'vue';
import type { PollCreateGameSort } from '@/types/poll-create';

defineProps<{
    activeCount: number;
    hasActiveFilters: boolean;
    loadingRecommendations: boolean;
    recommendationsError: string;
    noGroupHistory: boolean;
    wishlistAvailable?: boolean;
}>();

const emit = defineEmits<{
    clear: [];
    retry: [];
}>();

const open = defineModel<boolean>('open', { required: true });
const difficulty = defineModel<string>('difficulty', { required: true });
const duration = defineModel<string>('duration', { required: true });
const mode = defineModel<string>('mode', { required: true });
const sort = defineModel<PollCreateGameSort>('sort', { required: true });

const sortSelect = ref<HTMLSelectElement | null>(null);

// «Reintentar» desaparece mientras se calcula: el foco pasa al orden.
const retry = async () => {
    emit('retry');
    await nextTick();
    sortSelect.value?.focus();
};
</script>

<template>
    <!-- FILTROS DE JUEGOS -->
    <button
        type="button"
        :aria-expanded="open"
        aria-controls="poll-advanced-filters"
        class="mt-3 flex w-full items-center justify-between rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-left text-sm font-bold text-brand-ink sm:hidden dark:border-zinc-700 dark:bg-zinc-900 dark:text-highlight-ink"
        @click="open = !open"
    >
        <span
            >Filtros y orden
            <span v-if="activeCount">({{ activeCount }} activos)</span></span
        >
        <span aria-hidden="true">{{ open ? '−' : '+' }}</span>
    </button>
    <div id="poll-advanced-filters" :class="open ? 'block' : 'hidden sm:block'">
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label for="poll-filter-difficulty" class="text-sm font-bold">
                    Dificultad
                </label>

                <select
                    id="poll-filter-difficulty"
                    v-model="difficulty"
                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                >
                    <option value="all">Todas las dificultades</option>
                    <option value="easy">Ligero (hasta 2)</option>
                    <option value="medium">Medio (más de 2 hasta 3)</option>
                    <option value="hard">Experto (más de 3)</option>
                </select>
            </div>

            <div>
                <label for="poll-filter-duration" class="text-sm font-bold">
                    Duración máxima
                </label>

                <select
                    id="poll-filter-duration"
                    v-model="duration"
                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                >
                    <option value="all">Cualquier duración</option>
                    <option value="30">Hasta 30 minutos</option>
                    <option value="60">Hasta 60 minutos</option>
                    <option value="90">Hasta 90 minutos</option>
                    <option value="120">Hasta 120 minutos</option>
                    <option value="180">Hasta 180 minutos</option>
                </select>
            </div>
        </div>

        <!-- FILTRO DE MODALIDAD -->
        <div class="mt-4">
            <label for="poll-filter-mode" class="text-sm font-bold">
                Modalidad de juego
            </label>

            <select
                id="poll-filter-mode"
                v-model="mode"
                class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
            >
                <option value="all">Todas las modalidades</option>

                <option value="competitive">Competitivo</option>

                <option value="cooperative">Cooperativo</option>

                <option value="semi_cooperative">Semicooperativo</option>

                <option value="unknown">Sin clasificar</option>
            </select>
        </div>

        <button
            v-if="hasActiveFilters"
            type="button"
            class="mt-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            @click="emit('clear')"
        >
            Limpiar filtros
        </button>

        <!-- ORDEN -->

        <div class="mt-5 max-w-sm">
            <label for="poll-filter-sort" class="text-sm font-bold">
                Ordenar juegos por
            </label>

            <select
                id="poll-filter-sort"
                v-model="sort"
                ref="sortSelect"
                class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
            >
                <option value="name">Nombre</option>

                <option value="group_history">✨ Sugerencia del grupo</option>

                <option
                    v-if="wishlistAvailable || sort === 'wishlist'"
                    value="wishlist"
                >
                    ♥ Me apetece jugar (más interesados)
                </option>

                <option value="never_first">Nunca jugados primero</option>

                <option value="longest_unplayed">
                    Hace más tiempo que no salen
                </option>

                <option value="most_played">Más jugados</option>

                <option value="least_played">Menos jugados</option>
            </select>
        </div>
    </div>

    <p
        v-if="sort === 'group_history' && loadingRecommendations"
        role="status"
        class="mt-3 flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300"
    >
        <span
            class="h-4 w-4 animate-spin rounded-full border-2 border-brand border-t-transparent"
            aria-hidden="true"
        ></span>
        Calculando sugerencias para el grupo...
    </p>
    <div
        v-else-if="sort === 'group_history' && recommendationsError"
        role="alert"
        class="mt-3 flex flex-wrap items-center gap-2 text-sm text-orange-700 dark:text-orange-300"
    >
        <span>{{ recommendationsError }}</span>
        <button type="button" class="font-bold underline" @click="retry">
            Reintentar
        </button>
    </div>
    <p
        v-else-if="sort === 'group_history' && noGroupHistory"
        role="status"
        class="mt-3 text-sm text-zinc-600 dark:text-zinc-300"
    >
        No hay partidas registradas con estos jugadores y los juegos
        compatibles. La sugerencia prioriza los títulos menos jugados de tu
        colección.
    </p>
</template>
