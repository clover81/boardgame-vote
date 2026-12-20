<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, Gamepad2, Heart } from '@lucide/vue';
import type { DashboardFriendCatalog } from '@/types/dashboard';

defineProps<{ catalog: DashboardFriendCatalog }>();
</script>

<template>
    <section
        aria-labelledby="dashboard-wishlist-heading"
        class="space-y-4 rounded-2xl border border-brand/20 bg-card p-4 sm:p-5 dark:border-highlight/20"
    >
        <div class="flex items-start gap-3">
            <span
                aria-hidden="true"
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
            >
                <Heart class="size-6" />
            </span>
            <div class="min-w-0">
                <h2
                    id="dashboard-wishlist-heading"
                    class="text-lg font-black text-foreground"
                >
                    Me apetece jugar
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Marca los juegos que te apetece jugar con un corazón. Tu
                    lista es privada y puedes usarla para proponer juegos en las
                    sesiones.
                </p>
            </div>
        </div>

        <div class="grid gap-2 sm:grid-cols-2">
            <Link
                :href="catalog.browse_url"
                class="clover-primary flex min-h-11 items-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <Gamepad2
                    class="size-5 shrink-0 text-highlight"
                    aria-hidden="true"
                />
                <span class="flex-1">Explorar juegos del grupo</span>
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            </Link>
            <Link
                :href="catalog.wishlist_url"
                class="flex min-h-11 items-center gap-2 rounded-xl border border-border px-3 py-2.5 text-sm font-bold text-foreground transition hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:border-highlight/40"
            >
                <Heart class="size-5 shrink-0" aria-hidden="true" />
                <span class="flex-1">Ver mi lista personal</span>
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            </Link>
        </div>
    </section>
</template>
