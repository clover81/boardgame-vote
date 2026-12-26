<script setup lang="ts">
import type { ProgressiveList } from '@/lib/progressive-list';

/**
 * Una ficha de una lista larga (lib/progressive-list): la ficha si ya toca
 * pintarla o, mientras, un hueco de su tamaño con el aspecto de una ficha
 * vacía, oculto al lector de pantalla. Sin elementos de más: la ficha queda
 * como hija directa de la cuadrícula.
 */
const props = defineProps<{
    list: ProgressiveList;
    itemId: number;
    placeholderClass?: string;
}>();

// El hueco avisa a la lista si entra en la pantalla (va primero).
let observed: Element | null = null;
const track = (element: unknown) => {
    const next = element instanceof Element ? element : null;
    if (next === observed) return;
    if (observed) props.list.unobserve(observed);
    observed = next;
    if (next) props.list.observe(next, props.itemId);
};
</script>

<template>
    <slot v-if="list.ready(itemId)" />
    <div
        v-else
        :ref="track"
        :class="placeholderClass"
        :style="{ height: list.placeholderHeight(itemId) }"
        aria-hidden="true"
    />
</template>
