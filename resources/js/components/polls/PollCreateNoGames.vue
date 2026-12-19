<script setup lang="ts">
// Avisos de lista vacía del paso 3: ningún juego coincide con los filtros
// o las colecciones elegidas no tienen juegos para este grupo.
defineProps<{
    reason: 'filters' | 'no-collection' | 'no-compatible';
    playerCount: number;
}>();

const emit = defineEmits<{
    clear: [];
}>();
</script>

<template>
    <div
        v-if="reason === 'filters'"
        class="mt-6 rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-5 text-center dark:border-zinc-700 dark:bg-zinc-900"
    >
        <p class="font-bold text-zinc-800 dark:text-zinc-100">
            No hay juegos que coincidan con los filtros.
        </p>
        <button
            type="button"
            class="mt-2 text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            @click="emit('clear')"
        >
            Limpiar filtros
        </button>
    </div>

    <div
        v-else
        class="mt-6 rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-5 dark:border-zinc-700 dark:bg-zinc-900"
    >
        <p class="font-bold text-zinc-800 dark:text-zinc-100">
            {{
                reason === 'no-collection'
                    ? 'Selecciona una colección para ver sus juegos.'
                    : `No hay juegos para ${playerCount} jugadores en las colecciones seleccionadas.`
            }}
        </p>
        <p
            v-if="reason === 'no-compatible'"
            class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
        >
            Cambia los participantes o selecciona otra colección.
        </p>
    </div>
</template>
