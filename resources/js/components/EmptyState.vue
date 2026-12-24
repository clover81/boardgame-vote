<script setup lang="ts">
import type { Component } from 'vue';

/*
 * Estado vacío común: icono, una frase y la acción para empezar. Con
 * `filtered` es la variante discreta de «no hay resultados con estos
 * filtros»; sin él, la de «todavía no hay nada», que invita a empezar.
 */
withDefaults(
    defineProps<{
        icon: Component;
        title: string;
        text?: string | null;
        filtered?: boolean;
        /** Nivel del título: h2 si no hay otro encabezado delante. */
        headingLevel?: 'h2' | 'p';
    }>(),
    { text: null, filtered: false, headingLevel: 'h2' },
);
</script>

<template>
    <div
        class="rounded-2xl px-5 text-center"
        :class="
            filtered
                ? 'border border-dashed border-zinc-300 py-7 dark:border-zinc-700'
                : 'premium-panel py-8'
        "
    >
        <span
            class="mx-auto flex items-center justify-center rounded-2xl"
            :class="
                filtered
                    ? 'size-11 bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400'
                    : 'premium-pill size-14'
            "
            aria-hidden="true"
        >
            <component :is="icon" :class="filtered ? 'size-5' : 'size-7'" />
        </span>
        <component
            :is="headingLevel"
            class="premium-heading mt-3 text-lg font-black text-balance"
        >
            {{ title }}
        </component>
        <p
            v-if="text"
            class="premium-metadata mx-auto mt-1.5 max-w-sm text-sm leading-6 text-pretty"
        >
            {{ text }}
        </p>
        <div
            v-if="$slots.default"
            class="mt-5 flex flex-wrap justify-center gap-2"
        >
            <slot />
        </div>
    </div>
</template>
