<script setup lang="ts">
import type { Component } from 'vue';
import PhotoHero from '@/components/PhotoHero.vue';

defineProps<{
    title: string;
    subtitle?: string;
    kicker?: string;
    icon: Component;
}>();
</script>

<template>
    <!-- Cabecera común de las páginas del grupo, con el estilo de Quedadas. -->
    <PhotoHero
        :title="title"
        :subtitle="subtitle"
        :kicker="kicker ?? 'Grupo · Clover'"
        :icon="icon"
    />
</template>
