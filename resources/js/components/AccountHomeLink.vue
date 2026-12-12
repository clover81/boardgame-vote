<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';

defineProps<{ url?: string | null }>();
</script>

<template>
    <!-- Con la sesión iniciada como este invitado: vuelta a su Inicio. -->
    <a
        v-if="url"
        :href="url"
        class="-mt-2 mb-1 inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
    >
        <ArrowLeft class="size-4" aria-hidden="true" />
        Inicio
    </a>
</template>
