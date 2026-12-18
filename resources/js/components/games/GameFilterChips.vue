<script setup lang="ts" generic="Key extends string">
defineProps<{
    chips: { key: Key; label: string }[];
}>();

const emit = defineEmits<{
    remove: [key: Key, event: MouseEvent];
}>();
</script>

<template>
    <div
        class="mb-6 flex flex-wrap items-center gap-2"
        aria-label="Filtros aplicados"
    >
        <span
            class="mr-1 text-sm font-semibold text-zinc-500 dark:text-zinc-400"
            >Filtros aplicados:</span
        >
        <button
            v-for="chip in chips"
            :key="chip.key"
            type="button"
            :aria-label="`Quitar filtro ${chip.label}`"
            class="inline-flex max-w-full items-center gap-2 rounded-full border border-violet-200 bg-violet-100 px-3 py-2 text-xs font-bold text-violet-800 transition hover:bg-violet-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-violet-700/50 dark:bg-violet-950/60 dark:text-violet-200 dark:hover:bg-violet-900/80"
            @click="emit('remove', chip.key, $event)"
        >
            <span class="min-w-0 text-left wrap-anywhere">{{
                chip.label
            }}</span>
            <span aria-hidden="true">×</span>
        </button>
    </div>
</template>
