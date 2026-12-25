<script setup lang="ts">
import { ref } from 'vue';
import { ChevronDown } from '@lucide/vue';
import type {
    CatalogDifficulty,
    CatalogSortBy,
    PublicCatalogCollection,
} from '@/types/catalog';

defineProps<{
    playerOptions: number[];
    collections: PublicCatalogCollection[];
    gameModeOptions: [string, string][];
    advancedFilterCount: number;
    hasFilters: boolean;
    sortBy: CatalogSortBy;
    shareable: boolean;
    copyPending: boolean;
    linkMessage: string;
    manualLink: string;
    resultsCount: number;
}>();

const search = defineModel<string>('search', { required: true });
const playerCount = defineModel<number | ''>('playerCount', { required: true });
const collectionId = defineModel<number | ''>('collectionId', {
    required: true,
});
const durationLimit = defineModel<number | ''>('durationLimit', {
    required: true,
});
const difficulty = defineModel<CatalogDifficulty>('difficulty', {
    required: true,
});
const selectedGameMode = defineModel<string>('selectedGameMode', {
    required: true,
});
const showAdvancedFilters = defineModel<boolean>('showAdvancedFilters', {
    required: true,
});

const emit = defineEmits<{
    clear: [];
    copy: [];
    showResults: [];
}>();

const manualLinkInput = ref<HTMLInputElement | null>(null);

defineExpose({ focusManualLink: () => manualLinkInput.value?.focus() });
</script>

<template>
    <section class="catalog-premium-panel rounded-3xl p-3.5 sm:p-6">
        <!-- En el móvil, el título queda para lectores de pantalla y «Filtros»
             va junto a la búsqueda: los juegos aparecen antes. -->
        <div
            class="flex flex-wrap items-center justify-between gap-3"
            :class="hasFilters ? 'mb-3 md:mb-4' : 'mb-4 max-md:mb-0'"
        >
            <h2 class="text-xl font-black max-md:sr-only">
                Encuentra tu juego
            </h2>

            <button
                v-if="hasFilters"
                type="button"
                class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                @click="emit('clear')"
            >
                Limpiar filtros
            </button>
        </div>

        <div
            v-if="
                shareable &&
                (hasFilters || sortBy !== 'name' || linkMessage || copyPending)
            "
            class="mb-4"
        >
            <button
                v-if="hasFilters || sortBy !== 'name' || copyPending"
                type="button"
                :aria-disabled="copyPending"
                class="min-h-11 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 aria-disabled:cursor-wait aria-disabled:opacity-60"
                @click="emit('copy')"
            >
                {{ copyPending ? 'Copiando…' : 'Copiar enlace con filtros' }}
            </button>
            <p role="status" class="text-sm text-zinc-600">
                {{ linkMessage }}
            </p>
            <input
                v-if="manualLink"
                ref="manualLinkInput"
                :value="manualLink"
                aria-label="Enlace del catálogo con filtros"
                class="mt-2 w-full rounded-xl border border-zinc-300 p-2 text-sm"
                readonly
                @focus="($event.target as HTMLInputElement).select()"
            />
        </div>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <div>
                <label
                    for="catalog-search"
                    class="text-sm font-bold max-md:sr-only"
                >
                    Buscar juego
                </label>

                <div class="flex flex-wrap items-center gap-2 md:mt-2">
                    <input
                        id="catalog-search"
                        v-model="search"
                        type="search"
                        enterkeyhint="search"
                        placeholder="Buscar juego…"
                        class="catalog-premium-control min-h-11 min-w-0 flex-[1_1_8rem] rounded-xl px-3 py-2.5"
                    />
                    <button
                        type="button"
                        class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl border border-brand/20 bg-brand/10 px-3 py-2 text-sm font-bold text-brand-ink transition hover:bg-brand/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand md:hidden"
                        :aria-label="
                            showAdvancedFilters
                                ? 'Ocultar filtros'
                                : advancedFilterCount
                                  ? `Más filtros (${advancedFilterCount} ${advancedFilterCount === 1 ? 'activo' : 'activos'})`
                                  : 'Más filtros'
                        "
                        :aria-expanded="showAdvancedFilters"
                        aria-controls="catalog-filter-fields"
                        @click="showAdvancedFilters = !showAdvancedFilters"
                    >
                        {{ showAdvancedFilters ? 'Ocultar' : 'Filtros' }}
                        <span
                            v-if="!showAdvancedFilters && advancedFilterCount"
                            class="rounded-full bg-white px-2 py-0.5 text-xs"
                        >
                            {{ advancedFilterCount }}
                            <span class="sr-only">{{
                                advancedFilterCount === 1 ? 'activo' : 'activos'
                            }}</span>
                        </span>
                        <ChevronDown
                            class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="{ 'rotate-180': showAdvancedFilters }"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>

            <div
                id="catalog-filter-fields"
                :class="showAdvancedFilters ? 'contents' : 'hidden md:contents'"
            >
                <slot name="player-filter">
                    <div>
                        <label for="catalog-players" class="text-sm font-bold">
                            Jugadores ideales
                        </label>

                        <select
                            id="catalog-players"
                            v-model.number="playerCount"
                            class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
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
                        <p class="mt-2 text-xs text-zinc-500">
                            Solo juegos recomendados para ese número de
                            jugadores.
                        </p>
                    </div>
                </slot>

                <div>
                    <label for="catalog-collection" class="text-sm font-bold">
                        Colección
                    </label>

                    <select
                        id="catalog-collection"
                        v-model.number="collectionId"
                        class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Todas las colecciones</option>
                        <option
                            v-for="collection in collections"
                            :key="collection.id"
                            :value="collection.id"
                        >
                            {{ collection.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="catalog-duration" class="text-sm font-bold">
                        Tiempo disponible
                    </label>

                    <select
                        id="catalog-duration"
                        v-model.number="durationLimit"
                        class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Cualquier duración</option>
                        <option :value="30">Hasta 30 minutos</option>
                        <option :value="60">Hasta 1 hora</option>
                        <option :value="90">Hasta 1 h 30 min</option>
                        <option :value="120">Hasta 2 horas</option>
                        <option :value="180">Hasta 3 horas</option>
                    </select>
                </div>

                <div>
                    <label for="catalog-difficulty" class="text-sm font-bold">
                        Dificultad
                    </label>

                    <select
                        id="catalog-difficulty"
                        v-model="difficulty"
                        class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Cualquier dificultad</option>
                        <option value="light">🟢 Ligero (hasta 2)</option>
                        <option value="medium">🟡 Medio (2–3)</option>
                        <option value="heavy">🔴 Exigente (más de 3)</option>
                    </select>
                </div>

                <div>
                    <label for="catalog-game-mode" class="text-sm font-bold">
                        Tipo de juego
                    </label>

                    <select
                        id="catalog-game-mode"
                        v-model="selectedGameMode"
                        class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                    >
                        <option value="">Todos los tipos</option>
                        <option
                            v-for="[mode, label] in gameModeOptions"
                            :key="mode"
                            :value="mode"
                        >
                            {{ label }}
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <button
            v-if="showAdvancedFilters || hasFilters"
            type="button"
            class="mt-4 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand md:hidden"
            @click="emit('showResults')"
        >
            Ver {{ resultsCount }}
            {{ resultsCount === 1 ? 'juego' : 'juegos' }}
            <span aria-hidden="true">↓</span>
        </button>
    </section>
</template>
