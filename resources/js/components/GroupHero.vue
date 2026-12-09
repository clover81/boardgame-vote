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
        Cabecera común de las páginas del grupo. En móvil solo muestra el
        título: la barra superior ya dice dónde estamos y así las pestañas
        y el contenido quedan a la vista sin desplazarse.
    -->
    <header
        class="relative isolate overflow-hidden rounded-2xl px-4 py-3.5 text-white shadow-sm sm:p-7"
        style="background: var(--premium-start)"
    >
        <img
            src="/images/catalog-shelf-comic.webp"
            alt=""
            aria-hidden="true"
            class="pointer-events-none absolute inset-y-0 right-0 -z-10 h-full w-[55%] object-cover object-[center_40%]"
        />

        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 -z-10"
            style="
                background: linear-gradient(
                    90deg,
                    var(--premium-start) 30%,
                    transparent 100%
                );
            "
        />

        <div class="relative max-w-[85%]">
            <p
                class="hidden items-center gap-2 text-xs font-bold sm:flex"
                style="color: var(--premium-ideal-start)"
            >
                <component :is="icon" class="size-4" aria-hidden="true" />
                {{ kicker ?? 'Nuestro grupo · Clover' }}
            </p>

            <h1 class="text-xl font-black tracking-tight sm:mt-1.5 sm:text-4xl">
                {{ title }}
            </h1>

            <p v-if="subtitle" class="mt-1.5 hidden text-sm leading-6 sm:block">
                {{ subtitle }}
            </p>
        </div>
    </header>
</template>
