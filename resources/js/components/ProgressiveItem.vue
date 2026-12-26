<script setup lang="ts">
import type { ProgressiveList } from '@/lib/progressive-list';

/**
 * Una ficha de una lista larga (lib/progressive-list): la ficha si ya toca
 * pintarla o, mientras, un hueco de su tamaño con el aspecto de una ficha
 * vacía, oculto al lector de pantalla. Sin elementos de más: la ficha queda
 * como hija directa de la cuadrícula.
 */
defineProps<{
    list: ProgressiveList;
    itemId: number;
    placeholderClass?: string;
}>();
</script>

<template>
    <slot v-if="list.ready(itemId)" />
    <div
        v-else
        :class="placeholderClass"
        :style="{ height: list.placeholderHeight(itemId) }"
        aria-hidden="true"
    />
</template>
