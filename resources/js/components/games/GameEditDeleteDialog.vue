<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{
    gameName: string;
    deleting: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <div
                    class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                    aria-hidden="true"
                >
                    🗑️
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Eliminar este juego?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Estás a punto de eliminar definitivamente
                    <strong class="font-bold text-foreground">
                        {{ gameName }} </strong
                    >.
                </DialogDescription>
            </DialogHeader>

            <div
                class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm leading-6 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
            >
                <p class="font-bold">⚠️ Esta acción no se puede deshacer.</p>

                <p class="mt-2">
                    El borrado se bloqueará si el juego tiene partidas o aparece
                    en una votación. Al eliminar un juego sin uso también se
                    eliminarán sus expansiones.
                </p>
            </div>

            <DialogFooter class="mt-3 gap-2 sm:gap-3">
                <button
                    type="button"
                    class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    @click="open = false"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    :disabled="deleting"
                    class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('confirm')"
                >
                    {{ deleting ? 'Eliminando...' : 'Sí, eliminar juego' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
