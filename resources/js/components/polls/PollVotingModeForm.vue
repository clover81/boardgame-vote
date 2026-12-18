<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    pollId: number;
    updateUrl: string;
    requiredVoteCount: number;
    candidatesCount: number;
}>();

const saving = ref(false);

const maximumSlots = computed(() =>
    Math.max(1, Math.min(3, props.candidatesCount - 1)),
);

const selected = ref<number>(props.requiredVoteCount || 1);

// Al navegar entre juegos vinculados, actualizar el selector.
watch(
    () => [props.pollId, props.requiredVoteCount, props.candidatesCount],
    () => {
        selected.value = props.requiredVoteCount || 1;
    },
);

const save = () => {
    if (saving.value) return;

    router.patch(
        props.updateUrl,
        { ranking_slots: selected.value },
        {
            preserveScroll: true,
            onStart: () => {
                saving.value = true;
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
};
</script>

<template>
    <div
        class="mt-4 flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:flex-row sm:items-end dark:border-zinc-800 dark:bg-zinc-950"
    >
        <div class="min-w-0 flex-1">
            <label
                for="poll-ranking-mode"
                class="block text-sm font-bold text-zinc-900 dark:text-zinc-100"
            >
                Preferencias por jugador
            </label>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">
                Puedes cambiar la puntuación mientras nadie haya votado.
            </p>
            <select
                id="poll-ranking-mode"
                v-model.number="selected"
                class="mt-2 min-h-11 w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
            >
                <option
                    v-for="slots in maximumSlots"
                    :key="slots"
                    :value="slots"
                >
                    {{
                        slots === 1
                            ? '1 preferencia · 1 punto'
                            : slots === 2
                              ? '2 preferencias · 2 y 1 puntos'
                              : '3 preferencias · 3, 2 y 1 puntos'
                    }}
                </option>
            </select>
        </div>

        <button
            type="button"
            :disabled="saving || selected === requiredVoteCount"
            class="min-h-11 rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-40"
            @click="save"
        >
            {{ saving ? 'Guardando…' : 'Guardar puntuación' }}
        </button>
    </div>
</template>
