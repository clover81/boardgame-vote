<script setup lang="ts">
import { RefreshCw } from '@lucide/vue';
import { computed } from 'vue';

import { updatedAgoLabel } from '@/lib/auto-refresh';

const props = defineProps<{
    refreshing: boolean;
    failed: boolean;
    lastUpdated: number;
    now: number;
    /** Las páginas de invitado son siempre claras: sin colores de modo oscuro. */
    light?: boolean;
}>();
const emit = defineEmits<{ refresh: [] }>();

const label = computed(() =>
    props.refreshing
        ? 'Actualizando…'
        : updatedAgoLabel(props.lastUpdated, props.now),
);
</script>

<template>
    <!-- Discreto: los datos se actualizan solos y el botón queda por si acaso. -->
    <div
        class="inline-flex min-w-0 flex-wrap items-center gap-x-0.5 text-xs font-semibold text-zinc-600"
        :class="{ 'dark:text-zinc-300': !light }"
        data-auto-refresh
    >
        <span class="min-w-0">{{ label }}</span>
        <button
            type="button"
            class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-brand-ink hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50"
            :class="{ 'dark:hover:bg-white/10': !light }"
            :disabled="refreshing"
            aria-label="Actualizar ahora"
            @click="emit('refresh')"
        >
            <RefreshCw
                class="size-4"
                :class="{
                    'animate-spin motion-reduce:animate-none': refreshing,
                }"
                aria-hidden="true"
            />
        </button>
        <span
            v-if="failed"
            role="status"
            class="basis-full text-amber-800 dark:text-amber-300"
        >
            Sin conexión. Se volverá a intentar solo.
        </span>
    </div>
</template>
