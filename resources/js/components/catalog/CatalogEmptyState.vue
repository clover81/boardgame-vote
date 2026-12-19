<script setup lang="ts">
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

defineProps<{
    hasGames: boolean;
    hasFilters: boolean;
}>();

const emit = defineEmits<{ clear: [] }>();
</script>

<template>
    <div
        class="rounded-3xl border border-dashed border-zinc-300 bg-white px-6 py-16 text-center"
    >
        <p class="text-4xl">
            <PlayingCardsFanIcon
                class="mr-1 inline-block size-10 shrink-0 align-[-0.14em] text-brand-ink"
                aria-hidden="true"
            />
        </p>
        <h3 class="mt-4 text-xl font-black">
            {{
                hasGames
                    ? 'No hay juegos que coincidan'
                    : 'Todavía no hay juegos en este catálogo'
            }}
        </h3>
        <p v-if="hasGames" class="mt-2 text-sm text-zinc-500">
            Prueba con otras palabras o elimina alguno de los filtros aplicados.
        </p>
        <button
            v-if="hasGames && hasFilters"
            type="button"
            class="mt-5 min-h-11 rounded-xl px-4 font-bold text-brand-ink hover:bg-brand/5 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="emit('clear')"
        >
            Mostrar todos
        </button>
    </div>
</template>
