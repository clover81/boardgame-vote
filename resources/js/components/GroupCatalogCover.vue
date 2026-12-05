<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    href?: string | null;
    name: string;
}>();

const attributes = computed(() =>
    props.href
        ? {
              href: props.href,
              target: '_blank',
              rel: 'noopener noreferrer',
              'aria-label': `Abrir ficha pública de ${props.name} (nueva pestaña)`,
              title: `Ver ficha de ${props.name}`,
          }
        : {},
);
</script>

<template>
    <component
        :is="href ? 'a' : 'div'"
        v-bind="attributes"
        :class="
            href
                ? 'hover:ring-2 hover:ring-current focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2'
                : undefined
        "
    >
        <slot />
    </component>
</template>
