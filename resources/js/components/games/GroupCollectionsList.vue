<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';

defineProps<{
    collections: {
        id: number;
        name: string;
        owner_name: string;
        games_count: number;
    }[];
    addGameHref: string;
}>();
</script>

<template>
    <section class="mt-4" aria-label="Colecciones del grupo">
        <ul class="space-y-3">
            <li
                v-for="collection in collections"
                :key="collection.id"
                class="premium-card rounded-2xl p-4"
            >
                <p class="premium-heading text-lg font-bold wrap-anywhere">
                    {{ collection.name }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    De {{ collection.owner_name }} ·
                    {{ collection.games_count }}
                    {{ collection.games_count === 1 ? 'juego' : 'juegos' }}
                </p>
                <Link
                    :href="`/friends/collections/${collection.id}`"
                    class="premium-primary mt-3 flex min-h-11 w-full items-center justify-center rounded-xl px-4 text-sm font-bold"
                >
                    Ver juegos
                </Link>
            </li>
        </ul>
        <p
            class="mt-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
        >
            <span>¿Tienes juegos propios?</span>
            <Link
                :href="addGameHref"
                class="-my-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink dark:text-highlight-ink"
            >
                <Plus class="size-4 shrink-0" aria-hidden="true" />
                Añadir juego
            </Link>
        </p>
    </section>
</template>
