<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

defineProps<{
    className?: HTMLAttributes['class'];
    loading?: boolean;
}>();
</script>

<template>
    <span
        v-if="loading"
        class="clover-signature-motion"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    />
    <img
        v-else
        src="/icons/signature-192.png"
        width="192"
        height="192"
        alt=""
        aria-hidden="true"
        class="shrink-0 object-contain"
        :class="className"
        v-bind="$attrs"
    />
</template>
