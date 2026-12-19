<script setup lang="ts">
import { BrainCog } from '@lucide/vue';
import GameModeIcons from '@/components/GameModeIcons.vue';
import {
    catalogGameModeIcons,
    catalogGameModeText,
    formatCatalogComplexity,
    formatCatalogPlayers,
} from '@/lib/catalog-game';
import { formatCatalogPlaytime } from '@/lib/catalog-playtime';
import type { CatalogGameDetail } from '@/types/catalog-game';

defineProps<{
    game: CatalogGameDetail;
}>();
</script>

<template>
    <!-- DATOS PRINCIPALES -->
    <div
        class="catalog-stats mt-4 grid grid-cols-2 gap-2 min-[360px]:grid-cols-[repeat(auto-fit,minmax(5.5rem,1fr))] sm:mt-8 sm:grid-cols-3 sm:gap-3"
    >
        <div class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4">
            <p class="text-[11px] text-zinc-500 sm:text-xs">Jugadores</p>
            <p class="mt-1 text-base font-black sm:mt-2 sm:text-xl">
                {{ formatCatalogPlayers(game) }}
            </p>
        </div>

        <div class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4">
            <p class="text-[11px] text-zinc-500 sm:text-xs">Duración</p>
            <p
                class="mt-1 text-sm leading-snug font-black break-words sm:mt-2 sm:text-lg"
            >
                {{ formatCatalogPlaytime(game) }}
            </p>
        </div>

        <div class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4">
            <p class="text-[11px] text-zinc-500 sm:text-xs">Dificultad</p>
            <p
                class="mt-1 inline-flex items-center gap-1 text-sm font-black sm:mt-2 sm:gap-2 sm:text-xl"
            >
                <BrainCog
                    class="size-4 shrink-0 text-pink-600 sm:size-5"
                    :stroke-width="2"
                    aria-hidden="true"
                />{{ formatCatalogComplexity(game.complexity) }}
            </p>
        </div>
    </div>

    <!-- JUGADORES IDEALES -->
    <div
        v-if="game.ideal_player_counts.length"
        class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl border border-lime-200 bg-lime-50 p-3 sm:mt-5 sm:gap-3 sm:p-4"
    >
        <p class="text-sm font-bold text-zinc-700">Mejor número de jugadores</p>

        <div class="flex flex-wrap gap-2">
            <span
                v-for="count in game.ideal_player_counts"
                :key="count"
                class="rounded-lg bg-highlight px-3 py-1.5 text-sm font-black sm:rounded-xl sm:px-4 sm:py-2 sm:text-base"
            >
                {{ count }}
            </span>
        </div>
    </div>

    <p class="mt-3 text-sm font-medium text-zinc-500 sm:mt-5">
        Modalidad:
        <GameModeIcons
            :modes="catalogGameModeIcons(game)"
            tone="deep"
            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
        />
        {{ catalogGameModeText(game) }}
    </p>
</template>

<style scoped>
/* En móviles muy estrechos mantenemos dos columnas para que los datos no se aprieten. */
@media (max-width: 359px) {
    .catalog-stats > :last-child:nth-child(odd) {
        grid-column: 1 / -1;
    }
}
</style>
