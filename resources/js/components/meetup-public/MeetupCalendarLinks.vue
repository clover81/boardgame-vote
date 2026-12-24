<script setup lang="ts">
import { CalendarPlus, ChevronDown, Download } from '@lucide/vue';
import { ref, useId } from 'vue';

defineProps<{
    googleUrl: string;
    icsUrl: string;
}>();

// Un solo botón: al pulsarlo se eligen Google Calendar u otros calendarios.
const open = ref(false);
const optionsId = useId();
</script>

<template>
    <div class="mt-3">
        <button
            type="button"
            class="vote-premium-outline flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-3 py-2.5 text-sm font-bold text-brand-ink"
            :aria-expanded="open"
            :aria-controls="optionsId"
            @click="open = !open"
        >
            <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
            Añadir al calendario
            <ChevronDown
                class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
                :class="open ? 'rotate-180' : ''"
                aria-hidden="true"
            />
        </button>
        <div
            v-show="open"
            :id="optionsId"
            class="mt-2 grid gap-2 sm:grid-cols-2"
        >
            <a
                :href="googleUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="vote-premium-outline flex min-h-11 min-w-0 items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
            >
                <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                Añadir a Google Calendar
            </a>
            <a
                :href="icsUrl"
                class="vote-premium-outline flex min-h-11 min-w-0 items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
            >
                <Download class="size-5 shrink-0" aria-hidden="true" />
                Descargar para otros calendarios
            </a>
        </div>
    </div>
</template>
