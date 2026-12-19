<script setup lang="ts">
import type { PollCreateGame } from '@/types/poll-create';

defineProps<{
    games: PollCreateGame[];
    count: number;
}>();

const emit = defineEmits<{
    clear: [];
    remove: [gameId: number, event: MouseEvent];
}>();
</script>

<template>
    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            <span class="font-black text-brand-ink dark:text-highlight-ink">
                {{ count }}
            </span>

            juegos seleccionados
        </p>

        <div class="flex gap-2">
            <button
                v-if="count"
                type="button"
                class="text-sm font-semibold text-zinc-500 hover:text-red-500 dark:text-zinc-400"
                @click="emit('clear')"
            >
                Limpiar
            </button>
        </div>
    </div>

    <!-- ============================================== -->

    <!-- CANDIDATOS SELECCIONADOS -->
    <div
        v-if="games.length"
        class="mt-5 rounded-2xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
    >
        <p class="text-sm font-bold text-violet-900 dark:text-violet-200">
            Juegos seleccionados ({{ games.length }})
        </p>

        <p class="mt-1 text-xs text-violet-700 dark:text-violet-300">
            Pulsa la × para quitar un juego de la votación.
        </p>

        <div class="mt-3 flex flex-wrap gap-2">
            <button
                v-for="game in games"
                :key="game.id"
                type="button"
                :aria-label="`Quitar ${game.name} de los candidatos`"
                class="inline-flex max-w-full items-center gap-2 rounded-full border border-violet-200 bg-white px-3 py-2 text-xs font-bold text-violet-800 transition hover:border-red-300 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:border-violet-800 dark:bg-zinc-900 dark:text-violet-200"
                @click="emit('remove', game.id, $event)"
            >
                <span class="max-w-[220px] truncate">
                    {{ game.name }}
                </span>
                <span aria-hidden="true">×</span>
            </button>
        </div>
    </div>
</template>
