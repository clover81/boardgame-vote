<script setup lang="ts">
import { CalendarPlus, Download } from '@lucide/vue';

defineProps<{
    googleUrl: string;
    icsUrl: string;
}>();
</script>

<template>
    <div class="mt-3 flex flex-wrap gap-2">
        <a
            :href="googleUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="vote-premium-outline flex min-h-11 min-w-0 grow basis-[8.5rem] items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
        >
            <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
            <span class="sm:hidden">Google Calendar</span
            ><span class="max-sm:hidden">Añadir a Google Calendar</span>
        </a>
        <a
            :href="icsUrl"
            class="vote-premium-outline flex min-h-11 min-w-0 grow basis-[8.5rem] items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
        >
            <Download class="size-5 shrink-0" aria-hidden="true" />
            <span class="sm:hidden">Otros calendarios</span
            ><span class="max-sm:hidden">Descargar para otros calendarios</span>
        </a>
    </div>
</template>
