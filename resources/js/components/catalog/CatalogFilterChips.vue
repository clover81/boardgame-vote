<script setup lang="ts">
import type { CatalogFilterChip, CatalogFilterKey } from '@/types/catalog';

defineProps<{ chips: CatalogFilterChip[] }>();

const emit = defineEmits<{
    remove: [key: CatalogFilterKey, event: MouseEvent];
}>();
</script>

<template>
    <div
        class="mt-6 flex flex-wrap items-center gap-2"
        aria-label="Filtros aplicados"
    >
        <span class="mr-1 text-sm font-semibold text-zinc-600">
            Filtros aplicados:
        </span>

        <button
            v-for="chip in chips"
            :key="chip.key"
            type="button"
            :aria-label="`Quitar filtro ${chip.label}`"
            class="inline-flex min-h-11 max-w-full min-w-0 items-center gap-2 rounded-full bg-brand/10 px-3 py-2 text-xs font-bold text-brand-ink transition hover:bg-brand/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="emit('remove', chip.key, $event)"
        >
            <span class="max-w-xs min-w-0 text-left wrap-break-word">
                {{ chip.label }}
            </span>
            <span aria-hidden="true" class="shrink-0">×</span>
        </button>
    </div>
</template>
