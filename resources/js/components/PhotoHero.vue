<script setup lang="ts">
import { ref } from 'vue';
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        kicker?: string;
        caption?: string;
        icon: Component;
    }>(),
    { kicker: 'Clover', subtitle: undefined, caption: undefined },
);

// Algunas páginas devuelven el foco al título tras filtrar o borrar.
const heading = ref<HTMLHeadingElement | null>(null);
defineExpose({ heading });
</script>

<template>
    <!--
        Cabecera con la estantería de fondo, el mismo estilo que la página
        pública de una quedada: la foto ocupa toda la tarjeta y un degradado
        oscuro deja el texto legible.
    -->
    <header
        class="relative isolate min-w-0 overflow-hidden rounded-3xl bg-hero-deep text-white shadow-lg"
    >
        <img
            src="/images/catalog-shelf-comic.webp"
            alt=""
            aria-hidden="true"
            decoding="async"
            class="pointer-events-none absolute inset-0 -z-10 h-full w-full object-cover object-[center_40%] brightness-110 saturate-[1.15]"
        />
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-hero-deep/95 via-hero-mid/45 to-hero-deep/10 sm:from-hero-mid/75 sm:via-hero-mid/10 sm:to-transparent"
        />
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-r from-hero-deep/65 via-hero-mid/15 to-transparent sm:from-hero-deep/90 sm:via-hero-mid/35 sm:to-hero-deep/5"
        />

        <div class="p-4 sm:p-7">
            <div class="flex items-center gap-3">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11"
                >
                    <component :is="icon" class="size-6" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="font-bold">{{ kicker }}</p>
                    <p v-if="caption" class="text-xs text-violet-100">
                        {{ caption }}
                    </p>
                </div>
            </div>

            <h1
                ref="heading"
                tabindex="-1"
                class="mt-4 text-2xl font-black tracking-tight wrap-anywhere drop-shadow-[0_2px_10px_rgba(10,3,20,0.6)] focus:outline-none sm:text-4xl"
            >
                {{ title }}
            </h1>

            <p
                v-if="subtitle"
                class="mt-2 text-sm font-semibold wrap-anywhere text-violet-100 sm:text-base"
            >
                {{ subtitle }}
            </p>

            <slot />
        </div>
    </header>
</template>
