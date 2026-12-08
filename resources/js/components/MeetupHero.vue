<script setup lang="ts">
import { CalendarHeart } from '@lucide/vue';

defineProps<{
    title: string;
    subtitle?: string;
    compact?: boolean;
}>();
</script>

<template>
    <header
        class="meetup-hero relative isolate grid min-w-0 overflow-hidden rounded-2xl shadow-sm"
        :class="{ 'meetup-hero-compact': compact }"
    >
        <div
            class="relative z-10 min-w-0 sm:p-6"
            :class="compact ? 'p-3' : 'p-4'"
        >
            <p
                class="meetup-hero-kicker flex items-center gap-2 text-xs font-bold tracking-wide"
            >
                <CalendarHeart class="size-4 shrink-0" aria-hidden="true" />
                Quedadas · Clover
            </p>
            <h1
                class="mt-2 text-2xl font-black tracking-tight wrap-anywhere sm:text-3xl"
            >
                {{ title }}
            </h1>
            <p
                v-if="subtitle"
                class="mt-2 text-sm leading-5 wrap-anywhere sm:text-base sm:leading-6"
            >
                {{ subtitle }}
            </p>
            <slot />
        </div>
        <div
            class="meetup-hero-art relative min-w-0 overflow-hidden"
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
.meetup-hero {
    grid-template-columns: minmax(0, 1fr) minmax(0, 42%);
    background: var(--premium-start);
    color: #fff;
}

@media (max-width: 639px) {
    .meetup-hero-compact {
        grid-template-columns: minmax(0, 1fr) minmax(0, 34%);
    }
}

.meetup-hero-kicker {
    color: var(--premium-ideal-start);
}

.meetup-hero-art::after {
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, var(--premium-start), transparent 48%);
    content: '';
}

@media (min-width: 640px) {
    .meetup-hero {
        grid-template-columns: minmax(0, 1fr) minmax(0, 52%);
    }
}
</style>
