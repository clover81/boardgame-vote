<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    subtitle?: string;
    kicker?: string;
    icon: Component;
}>();
</script>

<template>
    <!--
        Cabecera común de las páginas del grupo, con el mismo formato que la
        de Quedadas: texto a la izquierda y la estantería a la derecha.
    -->
    <header
        class="group-hero relative isolate grid min-w-0 overflow-hidden rounded-2xl text-white shadow-sm"
    >
        <div class="relative z-10 min-w-0 p-4 sm:p-7">
            <p
                class="group-hero-kicker flex items-center gap-2 text-xs font-bold tracking-wide"
            >
                <component
                    :is="icon"
                    class="size-4 shrink-0"
                    aria-hidden="true"
                />
                {{ kicker ?? 'Grupo · Clover' }}
            </p>

            <h1
                class="mt-2 text-2xl font-black tracking-tight wrap-anywhere sm:mt-1.5 sm:text-4xl"
            >
                {{ title }}
            </h1>

            <p
                v-if="subtitle"
                class="mt-2 text-sm leading-5 wrap-anywhere sm:text-base sm:leading-6"
            >
                {{ subtitle }}
            </p>
        </div>

        <div
            class="group-hero-art relative min-w-0 overflow-hidden"
            aria-hidden="true"
        >
            <img
                src="/images/catalog-shelf-comic.webp"
                alt=""
                class="absolute inset-0 h-full w-full object-cover object-center brightness-110 saturate-[1.15]"
                decoding="async"
            />
        </div>
    </header>
</template>

<style scoped>
.group-hero {
    grid-template-columns: minmax(0, 1fr) minmax(0, 34%);
    background: var(--premium-start);
}

.group-hero-kicker {
    color: var(--premium-ideal-start);
}

.group-hero-art::after {
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, var(--premium-start), transparent 48%);
    content: '';
}

@media (min-width: 640px) {
    .group-hero {
        grid-template-columns: minmax(0, 1fr) minmax(0, 52%);
    }
}
</style>
