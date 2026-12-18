<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const open = defineModel<boolean>('open', { required: true });

defineProps<{
    name: string | undefined;
    syncInProgress: boolean;
    error: string;
    deleting: boolean;
}>();

defineEmits<{
    confirm: [];
    closeAutoFocus: [event: Event];
}>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="sm:max-w-md"
            @close-auto-focus="$emit('closeAutoFocus', $event)"
        >
            <DialogHeader>
                <div
                    class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                    aria-hidden="true"
                >
                    🗂️
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Eliminar esta colección?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Vas a eliminar la colección
                    <strong class="font-bold text-foreground">
                        {{ name }} </strong
                    >.
                </DialogDescription>
            </DialogHeader>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <p class="font-bold">⚠️ La colección desaparecerá.</p>

                <p class="mt-2">
                    Los juegos no se eliminarán y seguirán disponibles en las
                    demás colecciones a las que pertenezcan.
                </p>
            </div>

            <p
                v-if="syncInProgress || error"
                role="alert"
                class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300"
            >
                {{
                    syncInProgress
                        ? 'No puedes eliminar la colección mientras BGG la sincroniza.'
                        : error
                }}
            </p>

            <DialogFooter class="mt-3 gap-2 sm:gap-3">
                <button
                    type="button"
                    :disabled="deleting"
                    class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    @click="open = false"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    :disabled="deleting || syncInProgress"
                    class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:opacity-50"
                    @click="$emit('confirm')"
                >
                    {{ deleting ? 'Eliminando...' : 'Sí, eliminar colección' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
