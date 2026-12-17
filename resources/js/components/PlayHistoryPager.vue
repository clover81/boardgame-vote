<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';

defineProps<{
    page: number;
    pages: number;
    label: string;
}>();

const emit = defineEmits<{ change: [page: number] }>();
</script>

<template>
    <nav
        v-if="pages > 1"
        :aria-label="label"
        class="flex items-center justify-between gap-2"
    >
        <button
            type="button"
            class="premium-outline flex min-h-11 items-center gap-1 rounded-xl px-3 text-sm font-bold disabled:opacity-40"
            :disabled="page === 1"
            @click="emit('change', page - 1)"
        >
            <ChevronLeft class="size-4" aria-hidden="true" />
            Anterior
        </button>
        <span class="premium-metadata text-center text-xs">
            {{ page }} de {{ pages }}
        </span>
        <button
            type="button"
            class="premium-outline flex min-h-11 items-center gap-1 rounded-xl px-3 text-sm font-bold disabled:opacity-40"
            :disabled="page === pages"
            @click="emit('change', page + 1)"
        >
            Siguiente
            <ChevronRight class="size-4" aria-hidden="true" />
        </button>
    </nav>
</template>
