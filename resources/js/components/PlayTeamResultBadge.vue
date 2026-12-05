<script setup lang="ts">
import type { TeamResult } from '@/lib/play-results';

defineProps<{ result: TeamResult }>();
</script>

<template>
    <span
        class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
        :class="
            result === 'won'
                ? 'bg-lime-100 text-lime-900 dark:bg-lime-950 dark:text-lime-200'
                : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
        "
    >
        {{ result === 'won' ? 'Victoria del equipo' : 'Derrota del equipo' }}
    </span>
</template>
