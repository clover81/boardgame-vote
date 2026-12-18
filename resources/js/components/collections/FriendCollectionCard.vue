<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    collection: {
        id: number;
        name: string;
        owner_name: string;
        games_count: number;
    };
}>();

const emit = defineEmits<{
    openGames: [event: MouseEvent];
}>();
</script>

<template>
    <article
        class="premium-card collection-premium-card rounded-2xl p-4 sm:p-6"
    >
        <div
            class="flex flex-col gap-4 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
        >
            <div class="min-w-0">
                <h3 class="premium-heading text-lg font-bold wrap-anywhere">
                    {{ collection.name }}
                </h3>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    De {{ collection.owner_name }} ·
                    {{ collection.games_count }}
                    {{ collection.games_count === 1 ? 'juego' : 'juegos' }}
                </p>
                <p
                    class="mt-1 text-xs font-semibold text-violet-600 dark:text-violet-300"
                >
                    Solo consulta
                </p>
            </div>
            <Link
                :id="`collection-games-link-${collection.id}`"
                :href="`/friends/collections/${collection.id}`"
                @click="emit('openGames', $event)"
                :aria-label="`Ver juegos de ${collection.name}`"
                class="premium-primary inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl px-5 py-2 text-sm font-bold"
            >
                Ver juegos
            </Link>
        </div>
    </article>
</template>
