<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { Collection } from '@/types/collections';

defineProps<{
    collection: Collection | undefined;
    statusLabels: Record<string, string>;
}>();

const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <div
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="min-w-0">
            <h2 class="text-xl font-bold text-zinc-900 dark:text-zinc-100">
                <PlayingCardsFanIcon
                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                    aria-hidden="true"
                />
                Sincronización con BGG
            </h2>
            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                Actualiza tus juegos y expansiones en Clover sin modificar tu
                cuenta de BGG.
            </p>
            <p
                v-if="collection && !open"
                class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
            >
                Estado:
                {{
                    statusLabels[collection.bgg_sync_status] ??
                    'Sin información'
                }}
            </p>
        </div>
        <button
            type="button"
            :aria-expanded="open"
            aria-controls="bgg-panel-content"
            class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition-colors hover:border-brand hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700 dark:text-zinc-200"
            @click="open = !open"
        >
            {{ open ? 'Ocultar detalles' : 'Gestionar BGG' }}
            <ChevronDown
                class="size-4 transition-transform"
                :class="open ? 'rotate-180' : ''"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
