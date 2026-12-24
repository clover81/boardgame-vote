<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';

defineProps<{
    links: { label: string; href: string; icon: Component }[];
}>();
</script>

<template>
    <section aria-labelledby="shortcuts-heading">
        <h2 id="shortcuts-heading" class="text-lg font-black text-foreground">
            Atajos
        </h2>
        <!-- Una sola fila compacta: icono encima y texto corto debajo. -->
        <div
            class="mt-2 grid gap-2"
            :style="{
                gridTemplateColumns: `repeat(${Math.min(links.length, 3)}, minmax(0, 1fr))`,
            }"
        >
            <Link
                v-for="link in links"
                :key="link.href"
                :href="link.href"
                class="flex min-h-11 flex-col items-center justify-center gap-1.5 rounded-2xl border border-border bg-card px-1.5 py-3 text-center text-xs leading-tight font-bold break-words hyphens-auto text-foreground transition hover:border-brand/40 dark:hover:border-highlight/40"
            >
                <component
                    :is="link.icon"
                    class="size-5 shrink-0 text-brand-ink dark:text-highlight-ink"
                    aria-hidden="true"
                />
                {{ link.label }}
            </Link>
        </div>
    </section>
</template>
