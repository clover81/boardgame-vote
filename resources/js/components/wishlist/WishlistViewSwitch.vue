<script setup lang="ts">
import { Heart } from '@lucide/vue';

// «Todos | Me apetece»: elige entre todos los juegos y la lista personal.
defineProps<{
    allCount: number;
    savedCount: number;
}>();

const savedOnly = defineModel<boolean>({ required: true });

const option =
    'inline-flex min-h-11 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-full px-3.5 py-1 text-center text-sm leading-tight font-bold tabular-nums sm:flex-none transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none';
</script>

<template>
    <div
        role="group"
        aria-label="Qué juegos ver"
        class="catalog-premium-control flex w-full max-w-full gap-1 rounded-[1.6rem] p-1 sm:inline-flex sm:w-auto"
    >
        <button
            type="button"
            :class="[
                option,
                !savedOnly
                    ? 'bg-brand text-white shadow-sm'
                    : 'text-zinc-700 hover:text-brand-ink',
            ]"
            :aria-pressed="!savedOnly"
            @click="savedOnly = false"
        >
            Todos ({{ allCount }})
        </button>
        <button
            type="button"
            :class="[
                option,
                savedOnly
                    ? 'bg-brand text-white shadow-sm'
                    : 'text-zinc-700 hover:text-brand-ink',
            ]"
            :aria-pressed="savedOnly"
            @click="savedOnly = true"
        >
            <Heart
                class="size-4 shrink-0"
                :class="{ 'fill-current': savedOnly }"
                aria-hidden="true"
            />
            Me apetece ({{ savedCount }})
        </button>
    </div>
</template>
