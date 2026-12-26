<script setup lang="ts">
import { formatScore } from '@/lib/play-scores';

// Puntuación del equipo en partidas cooperativas, junto a su resultado.
defineProps<{ value: number }>();
</script>

<template>
    <span
        class="inline-flex rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
        data-team-score
    >
        Equipo:&nbsp;<span class="font-bold tabular-nums">{{
            formatScore(value)
        }}</span
        >&nbsp;{{ value === 1 ? 'punto' : 'puntos' }}
    </span>
</template>
