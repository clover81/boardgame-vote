<script setup lang="ts">
import { RotateCcw } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    pollId: number;
    redo: { block_reason: string | null; requires_word: boolean };
}>();

const redoConfirmation = ref('');
const redoingPoll = ref(false);
const canRedoPoll = computed(
    () =>
        props.redo.block_reason === null &&
        !redoingPoll.value &&
        (!props.redo.requires_word || redoConfirmation.value === 'ELIMINAR'),
);

const redoPoll = () => {
    if (!canRedoPoll.value) return;

    redoingPoll.value = true;
    router.delete(`/polls/${props.pollId}`, {
        data: {
            redo: true,
            ...(props.redo.requires_word
                ? { confirmation: redoConfirmation.value }
                : {}),
        },
        onFinish: () => {
            redoingPoll.value = false;
        },
    });
};
</script>

<template>
    <details
        class="mt-8 rounded-2xl border border-zinc-200 px-4 dark:border-zinc-800"
    >
        <summary
            class="premium-metadata min-h-11 cursor-pointer py-3 text-sm font-semibold"
        >
            Otras opciones
        </summary>
        <div class="space-y-3 pb-4">
            <p
                v-if="redo.block_reason"
                class="text-sm text-zinc-600 dark:text-zinc-400"
            >
                <span class="font-bold">No se puede rehacer:</span>
                {{ redo.block_reason }}
            </p>
            <template v-else>
                <p class="text-sm leading-6 text-zinc-700 dark:text-zinc-300">
                    Rehacer borra esta votación, con sus juegos y votos, y te
                    lleva a la quedada para prepararla de nuevo. La quedada y
                    sus invitados no cambian.
                </p>
                <label
                    v-if="redo.requires_word"
                    class="block text-sm font-semibold"
                >
                    Escribe ELIMINAR para confirmar.
                    <input
                        v-model="redoConfirmation"
                        type="text"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        placeholder="ELIMINAR"
                        :disabled="redoingPoll"
                        class="mt-2 min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-red-500"
                    />
                </label>
                <button
                    type="button"
                    :disabled="!canRedoPoll"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 hover:bg-red-50 disabled:opacity-50 sm:w-auto dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40"
                    @click="redoPoll"
                >
                    <RotateCcw class="size-4" aria-hidden="true" />
                    {{ redoingPoll ? 'Borrando…' : 'Rehacer votación' }}
                </button>
            </template>
        </div>
    </details>
</template>
