<script setup lang="ts">
import type { PlayHistoryStats } from '@/types/play-history';

defineProps<{
    stats: PlayHistoryStats;
}>();
</script>

<template>
    <div
        class="mb-4 flex flex-wrap gap-2 sm:mb-6 sm:grid sm:grid-cols-3 sm:gap-4"
    >
        <!-- PARTIDAS -->

        <div
            class="premium-panel history-premium-counter flex min-w-fit flex-1 basis-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
        >
            <p
                class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
            >
                Partidas
            </p>

            <p
                class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
            >
                {{ stats.total_plays }}
            </p>
        </div>

        <!-- JUEGOS -->

        <div
            class="premium-panel history-premium-counter flex min-w-fit flex-1 basis-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
        >
            <p
                class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
            >
                Juegos<span class="max-sm:sr-only"> distintos</span>
            </p>

            <p
                class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
            >
                {{ stats.unique_games }}
            </p>
        </div>

        <!-- JUGADORES -->

        <div
            class="premium-panel history-premium-counter flex min-w-fit flex-1 basis-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
        >
            <p
                class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
            >
                Jugadores<span class="max-sm:sr-only"> distintos</span>
            </p>

            <p
                class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
            >
                {{ stats.unique_players }}
            </p>
        </div>
    </div>
</template>
