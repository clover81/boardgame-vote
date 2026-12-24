<script setup lang="ts">
import { ref } from 'vue';

import type { VoteCandidateSort } from '@/lib/vote-page';

/*
|--------------------------------------------------------------------------
| Buscar y ordenar los juegos de la votación
|--------------------------------------------------------------------------
*/

defineProps<{
    candidateCount: number;
    visibleCount: number;
    showSearchConfirmation: boolean;
}>();

const search = defineModel<string>('search', { required: true });
const sort = defineModel<VoteCandidateSort>('sort', { required: true });

const emit = defineEmits<{
    goToConfirmation: [];
}>();

const candidateSearchInput = ref<HTMLInputElement | null>(null);

const clearCandidateSearch = (event: MouseEvent) => {
    search.value = '';

    if (event.detail === 0) candidateSearchInput.value?.focus();
};
</script>

<template>
    <div
        v-if="candidateCount >= 8"
        class="vote-premium-panel mb-4 rounded-xl border bg-white p-3 sm:p-4"
    >
        <label for="vote-candidate-search" class="text-sm font-bold"
            >Buscar juego</label
        >
        <input
            id="vote-candidate-search"
            ref="candidateSearchInput"
            v-model="search"
            type="search"
            class="mt-2 w-full rounded-xl border border-zinc-300 px-3 py-2.5 focus-visible:outline-2 focus-visible:outline-brand"
            placeholder="Nombre del juego…"
        />
        <p role="status" class="mt-2 text-sm text-zinc-600">
            {{
                !visibleCount
                    ? 'No hay juegos que coincidan con la búsqueda'
                    : visibleCount === 1
                      ? '1 juego encontrado'
                      : `${visibleCount} juegos encontrados`
            }}
        </p>
        <button
            v-if="!visibleCount"
            type="button"
            class="mt-2 min-h-11 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-brand"
            @click="clearCandidateSearch"
        >
            Mostrar todos los juegos
        </button>
        <button
            v-if="showSearchConfirmation"
            type="button"
            aria-controls="vote-confirmation"
            class="mt-2 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2 text-sm font-bold text-brand-ink hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="emit('goToConfirmation')"
        >
            Ver resumen y confirmar
            <span aria-hidden="true">↓</span>
        </button>
    </div>

    <!-- Como la búsqueda: con pocos juegos ordenar no aporta y los empuja
         hacia abajo. Siempre empieza en A–Z. -->
    <div
        v-if="candidateCount >= 8"
        class="mb-4 flex items-center justify-end gap-2"
    >
        <label
            for="vote-candidate-sort"
            class="text-sm font-semibold text-zinc-700"
        >
            Ordenar:
        </label>
        <select
            id="vote-candidate-sort"
            v-model="sort"
            class="min-h-11 rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-900 focus-visible:outline-2 focus-visible:outline-brand"
        >
            <option value="name">Nombre (A–Z)</option>
            <option value="name_desc">Nombre (Z–A)</option>
        </select>
    </div>
</template>
