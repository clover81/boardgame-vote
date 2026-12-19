<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="relative flex min-h-svh items-center justify-center overflow-hidden bg-[#f7f7f5] px-5 py-10 text-hero-deep sm:px-8 dark:bg-[#100d19] dark:text-white"
    >
        <div
            aria-hidden="true"
            class="pointer-events-none absolute top-12 -right-24 size-72 rounded-full bg-brand/10 blur-3xl dark:bg-brand/20"
        />
        <div
            aria-hidden="true"
            class="pointer-events-none absolute -bottom-28 -left-24 size-72 rounded-full bg-brand/10 blur-3xl dark:bg-brand/20"
        />

        <div class="relative z-10 w-full max-w-md">
            <div role="banner">
                <Link
                    :href="home()"
                    class="mx-auto flex w-fit items-center gap-3 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand"
                >
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-brand shadow-lg shadow-brand/15"
                    >
                        <RollingDicesIcon class="size-8 text-highlight-ink" />
                    </span>
                    <span class="flex flex-col">
                        <span
                            class="text-lg leading-tight font-extrabold tracking-tight"
                            >Juegos de mesa</span
                        >
                        <span
                            class="text-xs font-bold tracking-[0.2em] text-brand-ink uppercase dark:text-highlight-ink"
                            >Clover</span
                        >
                    </span>
                </Link>
            </div>

            <main
                class="mt-8 rounded-3xl border border-zinc-200/80 bg-white p-6 shadow-[0_16px_50px_rgba(24,20,36,0.07)] sm:p-8 dark:border-white/10 dark:bg-[#1b1628]"
            >
                <div class="mb-7 space-y-2 text-center">
                    <h1 class="text-2xl font-extrabold tracking-tight">
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400"
                    >
                        {{ description }}
                    </p>
                </div>
                <slot />
            </main>

            <footer
                class="mt-6 text-center text-xs text-zinc-500 dark:text-zinc-400"
            >
                Juegos de mesa · Clover
            </footer>
        </div>
    </div>
</template>
