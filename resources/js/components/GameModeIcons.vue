<script setup lang="ts">
import { Handshake, Swords } from '@lucide/vue';
import { computed } from 'vue';

// Espadas para competitivo y manos estrechadas para cooperativo; el resto
// de modalidades se muestran solo con texto.
// Las clases (tamaño, margen, visibilidad) se aplican a cada icono.
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modes: readonly (string | null | undefined)[];
        tone?: 'soft' | 'deep' | 'current';
    }>(),
    { tone: 'soft' },
);

const icons = {
    competitive: Swords,
    cooperative: Handshake,
} as const;

const tones = {
    soft: {
        competitive: 'text-orange-500 dark:text-orange-300',
        cooperative: 'text-blue-600 dark:text-blue-300',
    },
    deep: {
        competitive: 'text-orange-700',
        cooperative: 'text-blue-700',
    },
    current: {
        competitive: 'text-current',
        cooperative: 'text-current',
    },
} as const;

type IconMode = keyof typeof icons;

const shown = computed(() =>
    (['competitive', 'cooperative'] as IconMode[]).filter((mode) =>
        props.modes.includes(mode),
    ),
);
</script>

<template>
    <component
        :is="icons[mode]"
        v-for="mode in shown"
        :key="mode"
        v-bind="$attrs"
        :class="tones[tone][mode]"
        :stroke-width="2.2"
        aria-hidden="true"
    />
</template>
