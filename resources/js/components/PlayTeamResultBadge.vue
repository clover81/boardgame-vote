<script setup lang="ts">
import type { TeamResult } from '@/lib/play-results';

// Resultado de una partida cooperativa. Es el único sitio que lo pinta, para
// que se vea igual en Inicio, el historial, el grupo y las fichas.
defineProps<{ result: TeamResult }>();
</script>

<template>
    <span
        class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold"
        :class="
            result === 'won'
                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
        "
        :data-team-result="result"
    >
        {{ result === 'won' ? 'Victoria del equipo' : 'Derrota del equipo' }}
    </span>
</template>
