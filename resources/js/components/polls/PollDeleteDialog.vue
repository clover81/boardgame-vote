<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { PollListPoll } from '@/types/poll-list';

defineProps<{
    poll: PollListPoll | null;
    requiresWord: boolean;
    canConfirm: boolean;
    deleting: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });
const confirmation = defineModel<string>('confirmation', { required: true });

const emit = defineEmits<{
    confirm: [];
    closeAutoFocus: [event: Event];
}>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="sm:max-w-md"
            @close-auto-focus="emit('closeAutoFocus', $event)"
        >
            <DialogHeader>
                <DialogTitle
                    >¿Eliminar esta votación definitivamente?</DialogTitle
                >
                <DialogDescription class="pt-2">
                    Vas a eliminar «{{ poll?.name }}». Esta acción no se puede
                    deshacer.
                </DialogDescription>
            </DialogHeader>

            <div
                class="space-y-3 text-sm leading-6 text-zinc-700 dark:text-zinc-300"
            >
                <p>
                    Se eliminarán los votos, candidatos y participantes
                    asociados a esta votación.
                </p>

                <p
                    v-if="poll?.votes_count"
                    class="font-semibold text-red-700 dark:text-red-300"
                >
                    Contiene {{ poll?.votes_count }}
                    registros de voto, incluidas las preferencias.
                </p>

                <p>
                    Los juegos del catálogo, tus jugadores y las partidas
                    registradas se conservarán.
                </p>

                <p v-if="poll?.session_position === 2" class="font-semibold">
                    La votación del primer juego de la sesión no se eliminará.
                </p>
            </div>

            <div v-if="requiresWord" class="mt-2">
                <label
                    for="delete-poll-confirmation"
                    class="block text-sm font-semibold text-zinc-800 dark:text-zinc-200"
                >
                    Escribe ELIMINAR para confirmar
                </label>
                <input
                    id="delete-poll-confirmation"
                    v-model="confirmation"
                    type="text"
                    autocomplete="off"
                    class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                    placeholder="ELIMINAR"
                />
            </div>

            <DialogFooter class="mt-3 gap-2">
                <button
                    type="button"
                    :disabled="deleting"
                    class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold dark:border-zinc-700"
                    @click="open = false"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    :disabled="!canConfirm"
                    class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('confirm')"
                >
                    {{
                        deleting ? 'Eliminando...' : 'Eliminar definitivamente'
                    }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
