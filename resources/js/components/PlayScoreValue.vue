<script setup lang="ts">
import { formatScore } from '@/lib/play-scores';

// Puntos de un participante junto a su nombre: discretos y legibles por
// lector de pantalla («42 puntos»).
defineProps<{ value: number }>();
</script>

<template>
    <span
        class="ml-1.5 inline-flex items-baseline border-l border-zinc-300 pl-1.5 font-bold text-zinc-900 tabular-nums dark:border-zinc-600 dark:text-zinc-50"
        data-play-score
        >{{ formatScore(value) }}<span class="sr-only">&nbsp;puntos</span></span
    >
</template>
