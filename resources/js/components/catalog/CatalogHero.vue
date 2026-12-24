<script setup lang="ts">
import { catalogHero, heroSizes } from '@/lib/hero-images';
import { Link } from '@inertiajs/vue3';
import { Dices, Layers3, Trophy } from '@lucide/vue';

defineProps<{
    ownerName?: string;
    basePath?: string;
    showHomeLink?: boolean;
    gamesCount: number;
    collectionsCount: number;
}>();
</script>

<template>
    <header
        class="relative isolate overflow-hidden rounded-[28px] bg-hero-deep text-white shadow-xl shadow-hero-deep/15 sm:rounded-[32px]"
    >
        <!-- Ilustración independiente del contenido, optimizada y decorativa. -->
        <img
            :src="catalogHero.src"
            :srcset="catalogHero.srcset"
            :sizes="heroSizes"
            fetchpriority="high"
            alt=""
            aria-hidden="true"
            width="1672"
            height="941"
            loading="eager"
            decoding="async"
            class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[center_40%] sm:object-[center_35%]"
        />
        <!-- Degradados para garantizar la lectura en móvil y escritorio. -->
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 bg-gradient-to-r from-hero-deep/90 via-hero-mid/35 to-hero-deep/10"
        ></div>
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 bg-gradient-to-t from-hero-mid/70 via-hero-mid/10 to-transparent"
        ></div>

        <div
            class="relative z-10 flex min-h-[220px] flex-col justify-between gap-4 px-5 py-4 sm:min-h-[360px] sm:gap-10 sm:px-8 sm:py-8 lg:min-h-[390px] lg:px-10 lg:py-9"
        >
            <div>
                <Link
                    data-back-link
                    v-if="basePath || showHomeLink"
                    :href="
                        basePath
                            ? '/collections#friend-collections'
                            : '/dashboard'
                    "
                    class="mb-5 inline-flex min-h-11 items-center text-sm font-bold text-highlight-ink underline-offset-4 hover:underline focus-visible:underline"
                >
                    {{
                        basePath
                            ? '← Volver a mis colecciones'
                            : '← Volver a Inicio'
                    }}
                </Link>
                <div class="flex items-center gap-3 sm:gap-4">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-14"
                        aria-hidden="true"
                    >
                        <Trophy class="size-6 sm:size-7" :stroke-width="2.2" />
                    </span>
                    <div class="min-w-0 drop-shadow-sm">
                        <p
                            class="text-base leading-tight font-black tracking-tight sm:text-xl"
                        >
                            Juegos de mesa
                        </p>
                        <p
                            class="mt-1 text-xs font-medium text-zinc-200 sm:text-sm"
                        >
                            Clover
                        </p>
                    </div>
                </div>
            </div>

            <div
                class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8"
            >
                <div class="min-w-0 lg:max-w-[70%]">
                    <h1
                        class="max-w-full text-[1.9rem] leading-[1.08] font-black tracking-tight break-words text-white drop-shadow-[0_2px_12px_rgba(0,0,0,0.45)] sm:text-[3rem] lg:text-[3.35rem]"
                    >
                        {{
                            ownerName
                                ? `Colección de ${ownerName}`
                                : 'Catálogo de juegos'
                        }}
                    </h1>
                    <p
                        v-if="basePath"
                        class="mt-3 text-sm font-bold text-highlight-ink"
                    >
                        Solo consulta
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center gap-2 text-xs font-bold sm:gap-3 sm:text-sm lg:shrink-0 lg:justify-end"
                >
                    <span
                        class="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 bg-hero-mid/65 px-4 py-2 text-white shadow-sm backdrop-blur-sm"
                    >
                        <Dices
                            class="size-4 shrink-0 text-highlight-ink sm:size-5"
                            aria-hidden="true"
                        />
                        {{ gamesCount }}
                        {{ gamesCount === 1 ? 'juego' : 'juegos' }}
                    </span>
                    <span
                        class="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 bg-hero-mid/65 px-4 py-2 text-white shadow-sm backdrop-blur-sm"
                    >
                        <Layers3
                            class="size-4 shrink-0 text-highlight-ink sm:size-5"
                            aria-hidden="true"
                        />
                        {{ collectionsCount }}
                        {{
                            collectionsCount === 1 ? 'colección' : 'colecciones'
                        }}
                    </span>
                </div>
            </div>
        </div>
    </header>
</template>
