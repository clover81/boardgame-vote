<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    // Lo que falta para poder guardar, en minúscula: «el juego», «quién jugó».
    hints: string[];
    disabled: boolean;
    processing: boolean;
    label: string;
    processingLabel: string;
}>();

// Una sola línea corta en la barra fija: «Falta elegir el juego y quién jugó».
const missing = computed(() =>
    props.hints.length ? `Falta elegir ${props.hints.join(' y ')}.` : '',
);
</script>

<template>
    <p role="status" class="sr-only">
        {{ processing ? 'Guardando la partida…' : '' }}
    </p>

    <!-- En móvil el botón queda siempre a mano sobre la barra inferior. -->
    <div
        class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
    >
        <!-- La región existe siempre para que los cambios se anuncien. -->
        <p
            aria-live="polite"
            class="px-2 text-sm text-zinc-600 empty:hidden sm:px-0 dark:text-zinc-400"
            :class="!processing && hints.length ? 'mb-2 sm:mb-3' : ''"
        >
            <template v-if="!processing">{{ missing }}</template>
        </p>

        <button
            type="submit"
            :disabled="disabled"
            class="play-premium-submit w-full rounded-2xl bg-brand px-6 py-3.5 text-lg font-black text-white shadow-[0_12px_28px_rgba(82,0,255,0.18)] transition-[background-color,transform,box-shadow] duration-200 hover:-translate-y-0.5 hover:bg-brand-hover hover:shadow-[0_14px_32px_rgba(82,0,255,0.28)] focus-visible:ring-4 focus-visible:ring-violet-400/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none sm:py-4"
        >
            {{ processing ? processingLabel : label }}
        </button>
    </div>
</template>
