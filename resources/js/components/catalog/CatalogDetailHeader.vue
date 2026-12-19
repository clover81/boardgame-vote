<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

defineProps<{
    href: string;
    returnHandlers: { onStart: () => void; onFinish: () => void };
}>();
</script>

<template>
    <header class="catalog-premium-header bg-hero-deep text-white">
        <div
            class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-8 sm:py-4"
        >
            <Link
                data-back-link
                :href="href"
                v-bind="returnHandlers"
                class="inline-flex min-h-11 items-center gap-2 rounded-lg text-sm font-semibold text-zinc-300 transition hover:text-highlight-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-highlight active:opacity-70"
            >
                ← Volver al catálogo
            </Link>

            <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11 sm:rounded-2xl"
                    aria-hidden="true"
                >
                    <PlayingCardsFanIcon
                        class="!m-0 !size-5 shrink-0 sm:!size-6"
                    />
                </span>
                <div class="min-w-0">
                    <p
                        class="text-xs leading-tight font-black tracking-tight sm:text-lg"
                    >
                        Juegos de mesa
                    </p>
                    <p
                        class="mt-0.5 text-[11px] font-medium text-zinc-300 sm:mt-1 sm:text-xs"
                    >
                        Clover
                    </p>
                </div>
            </div>
        </div>
    </header>
</template>
