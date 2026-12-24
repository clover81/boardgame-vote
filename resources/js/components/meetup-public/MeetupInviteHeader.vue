<script setup lang="ts">
import { catalogHero, heroSizes } from '@/lib/hero-images';
import { CalendarHeart } from '@lucide/vue';

defineProps<{
    guestName: string;
    meetupName: string;
    dateLabel: string;
}>();
</script>

<template>
    <header
        class="relative isolate overflow-hidden rounded-3xl bg-[#302047] text-white shadow-lg"
    >
        <img
            :src="catalogHero.src"
            :srcset="catalogHero.srcset"
            :sizes="heroSizes"
            fetchpriority="high"
            alt=""
            aria-hidden="true"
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
                    <CalendarHeart class="size-6" aria-hidden="true" />
                </span>
                <div>
                    <p class="font-bold">Clover</p>
                    <p class="text-xs text-violet-100">Invitación personal</p>
                </div>
            </div>

            <p class="mt-4 text-lg font-bold wrap-anywhere text-highlight-ink">
                ¡Hola, {{ guestName }}!
            </p>

            <h1
                class="mt-1 text-2xl font-black tracking-tight wrap-anywhere sm:text-4xl"
            >
                {{ meetupName }}
            </h1>

            <p class="mt-2 text-sm font-semibold text-violet-100 sm:text-base">
                {{ dateLabel }}
            </p>
        </div>
    </header>
</template>
