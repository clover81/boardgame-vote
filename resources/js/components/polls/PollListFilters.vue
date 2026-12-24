<script setup lang="ts">
import { ref } from 'vue';
import { Search } from '@lucide/vue';
import type { PollListCollection } from '@/types/poll-list';

defineProps<{
    collections: PollListCollection[];
    filterStatus: string;
    filteredCount: number;
    hasActiveFilters: boolean;
}>();

const search = defineModel<string>('search', { required: true });
const collectionId = defineModel<number | null>('collectionId', {
    required: true,
});

const emit = defineEmits<{
    searchInput: [event: Event];
    flush: [];
    apply: [];
    clear: [];
}>();

const searchInput = ref<HTMLInputElement | null>(null);

// «Reintentar» desaparece mientras se actualiza: el foco pasa al buscador.
const retry = () => {
    emit('apply');
    searchInput.value?.focus({ preventScroll: true });
};
</script>

<template>
    <section class="premium-panel mt-3 rounded-2xl p-3 sm:mt-4 sm:p-5">
        <div
            class="grid gap-2 sm:gap-3"
            :class="
                collections.length > 1 || collectionId !== null
                    ? 'md:grid-cols-2'
                    : ''
            "
        >
            <!-- BUSCAR -->

            <div>
                <label
                    for="poll-search"
                    class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                >
                    Buscar
                </label>

                <div class="relative sm:mt-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-zinc-500 dark:text-zinc-400"
                        aria-hidden="true"
                    />
                    <input
                        id="poll-search"
                        ref="searchInput"
                        v-model="search"
                        type="search"
                        class="premium-control min-h-11 w-full rounded-xl py-2.5 pr-3 pl-9"
                        placeholder="Buscar votación…"
                        @input="emit('searchInput', $event)"
                        @keydown.enter="!$event.isComposing && emit('flush')"
                    />
                </div>
            </div>

            <!-- COLECCIÓN: solo si hay más de una entre la que elegir. -->

            <div v-if="collections.length > 1 || collectionId !== null">
                <label
                    for="poll-collection"
                    class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                >
                    Colección
                </label>

                <select
                    id="poll-collection"
                    @change="emit('apply')"
                    v-model="collectionId"
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-2.5 sm:mt-1"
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
        </div>

        <div
            class="premium-divider mt-2 flex min-h-8 items-center justify-between border-t pt-2 sm:mt-3"
        >
            <p role="status" class="text-sm text-zinc-500 dark:text-zinc-400">
                <template v-if="filterStatus === 'pending'">
                    Actualizando votaciones…
                </template>
                <template v-else-if="filterStatus === 'idle'">
                    {{ filteredCount }}
                    {{ filteredCount === 1 ? 'votación' : 'votaciones' }}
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
        <div
            v-if="filterStatus === 'failed'"
            class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"
        >
            <p role="alert" class="text-sm text-red-700 dark:text-red-300">
                No se han podido actualizar las votaciones.
                <template v-if="filteredCount">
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
    </section>
</template>
