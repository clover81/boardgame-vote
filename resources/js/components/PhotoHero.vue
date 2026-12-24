<script setup lang="ts">
import { catalogHero, heroSizes } from '@/lib/hero-images';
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
        pública de una sesión: la foto ocupa toda la tarjeta y un degradado
        oscuro deja el texto legible.
    -->
    <header
        class="relative isolate min-w-0 overflow-hidden rounded-3xl bg-hero-deep text-white shadow-lg"
    >
        <img
            :src="catalogHero.src"
            :srcset="catalogHero.srcset"
            :sizes="heroSizes"
            fetchpriority="high"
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

        <!-- Compacta: icono a la izquierda y, a su lado, el contexto, el
             título y el subtítulo. Deja ver el contenido nada más entrar. -->
        <div class="px-4 py-3.5 sm:p-7">
            <div class="flex items-center gap-3 sm:gap-4">
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-highlight ring-1 ring-white/25 backdrop-blur-sm sm:size-14"
                >
                    <component
                        :is="icon"
                        class="size-6 sm:size-7"
                        aria-hidden="true"
                    />
                </span>
                <div class="min-w-0">
                    <p
                        class="text-[11px] font-bold tracking-[0.08em] text-violet-100 uppercase sm:text-xs"
                    >
                        {{ kicker
                        }}<template v-if="caption"> · {{ caption }}</template>
                    </p>
                    <h1
                        ref="heading"
                        tabindex="-1"
                        class="text-xl leading-tight font-black tracking-tight wrap-anywhere drop-shadow-[0_2px_10px_rgba(10,3,20,0.6)] focus:outline-none sm:text-4xl"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="mt-0.5 text-xs font-semibold wrap-anywhere text-violet-100 sm:mt-1.5 sm:text-base"
                    >
                        {{ subtitle }}
                    </p>
                </div>
            </div>

            <slot />
        </div>
    </header>
</template>
