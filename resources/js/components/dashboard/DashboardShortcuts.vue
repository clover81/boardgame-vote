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
        <div class="mt-3 grid grid-cols-2 gap-2">
            <Link
                v-for="link in links"
                :key="link.href"
                :href="link.href"
                class="flex flex-col gap-2 rounded-2xl border border-border bg-card p-4 text-sm font-bold text-foreground transition hover:border-brand/40 dark:hover:border-highlight/40"
            >
                <component
                    :is="link.icon"
                    class="size-5 text-brand-ink dark:text-highlight-ink"
                />
                {{ link.label }}
            </Link>
        </div>
    </section>
</template>
