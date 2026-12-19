<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { focusWasLost } from '@/lib/focus';

const props = defineProps<{
    error: string | null;
    disabled: boolean;
    deleting: boolean;
}>();

const emit = defineEmits<{ delete: [] }>();

const deleteButton = ref<HTMLButtonElement | null>(null);

// Mientras se borra el botón está desactivado y el foco se pierde.
watch(
    () => props.deleting,
    async (deleting) => {
        if (deleting) return;
        await nextTick();
        if (focusWasLost()) deleteButton.value?.focus();
    },
);
</script>

<template>
    <section
        aria-labelledby="danger-zone-title"
        class="rounded-2xl border border-red-200 bg-red-50/50 p-5 sm:p-6 dark:border-red-900 dark:bg-red-950/10"
    >
        <p
            id="danger-zone-title"
            class="text-xs font-black tracking-wide text-red-600 dark:text-red-400"
        >
            ZONA DE PELIGRO
        </p>

        <h2 class="mt-2 text-xl font-bold text-red-700 dark:text-red-300">
            Eliminar juego definitivamente
        </h2>

        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Solo se puede borrar definitivamente un juego sin partidas ni
            participación en votaciones. Si tiene historial, puedes quitarlo de
            tus colecciones sin perder datos.
        </p>

        <p
            v-if="error"
            role="alert"
            class="mt-3 text-sm font-semibold text-red-700 dark:text-red-400"
        >
            {{ error }}
        </p>

        <button
            ref="deleteButton"
            type="button"
            :disabled="disabled"
            class="mt-4 rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
            @click="emit('delete')"
        >
            {{ deleting ? 'Eliminando...' : 'Eliminar definitivamente' }}
        </button>
    </section>
</template>
