<script setup lang="ts">
import { Plus } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    hasMeetup: boolean;
    proposedCount: number;
    pendingProposedCount: number;
    processing: boolean;
    refreshingProposals: boolean;
    refreshMessage: string;
    canIncludeCollections: boolean;
    hasActiveFilters: boolean;
    foundCount: number;
}>();

const emit = defineEmits<{
    addProposed: [];
    refreshProposals: [];
    includeCollections: [];
}>();

const search = defineModel<string>('search', { required: true });
const suggestedOnly = defineModel<boolean>('suggestedOnly', { required: true });

const input = ref<HTMLInputElement | null>(null);

const preventSearchSubmit = (event: KeyboardEvent) => {
    if (!event.isComposing) {
        event.preventDefault();
    }
};

defineExpose({ input });
</script>

<template>
    <div class="mt-5">
        <label for="game-search" class="text-sm font-bold">
            Buscar juego
        </label>

        <div class="relative mt-2">
            <input
                id="game-search"
                ref="input"
                v-model="search"
                @keydown.enter="preventSearchSubmit"
                type="search"
                placeholder="Buscar por nombre: castillo blanco..."
                class="premium-control min-h-11 w-full rounded-xl px-3 py-3"
            />
        </div>

        <div
            v-if="hasMeetup"
            class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2"
        >
            <label
                v-if="proposedCount"
                class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-bold"
            >
                <input
                    v-model="suggestedOnly"
                    type="checkbox"
                    class="size-4 accent-brand"
                />
                Solo juegos sugeridos
            </label>
            <button
                v-if="pendingProposedCount"
                type="button"
                :disabled="processing"
                class="premium-secondary inline-flex min-h-11 items-center gap-1.5 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                @click="emit('addProposed')"
            >
                <Plus class="size-4 shrink-0" aria-hidden="true" />
                {{
                    pendingProposedCount === 1
                        ? 'Añadir el sugerido'
                        : `Añadir los ${pendingProposedCount} sugeridos`
                }}
            </button>
            <button
                type="button"
                :disabled="refreshingProposals || processing"
                class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                @click="emit('refreshProposals')"
            >
                {{
                    refreshingProposals
                        ? 'Actualizando…'
                        : 'Actualizar propuestas'
                }}
            </button>
        </div>
        <p
            v-if="refreshMessage"
            role="status"
            class="premium-metadata mt-2 text-sm"
        >
            {{ refreshMessage }}
        </p>
        <button
            v-if="canIncludeCollections"
            type="button"
            class="premium-outline mt-2 min-h-11 rounded-xl px-3 text-sm font-bold"
            @click="emit('includeCollections')"
        >
            Incluir colecciones de los juegos sugeridos
        </button>

        <p
            v-if="hasActiveFilters"
            class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
        >
            {{ foundCount }}
            juegos encontrados
        </p>
    </div>
</template>
