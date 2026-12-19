<script setup lang="ts">
import { Hourglass } from '@lucide/vue';

/** Fase en espera: el organizador aún no ha desbloqueado este paso. */
defineProps<{
    title: string;
    text: string;
}>();
</script>

<template>
    <section
        role="status"
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-6 text-center"
    >
        <span
            class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-violet-50 text-brand-ink"
            aria-hidden="true"
        >
            <Hourglass class="size-7" />
        </span>
        <h2 class="mt-3 text-lg font-black">
            {{ title }}
        </h2>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-zinc-600">
            {{ text }}
        </p>
        <p class="mt-3 text-xs font-semibold text-zinc-500">
            No hace falta que recargues: te avisaremos aquí.
        </p>
    </section>
</template>
