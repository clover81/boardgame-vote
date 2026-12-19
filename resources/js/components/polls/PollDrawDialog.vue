<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps<{
    /** Dirección del sorteo, con la vuelta a la quedada o la lista. */
    drawUrl: string;
    canDraw: boolean;
    /** Juegos empatados que entran en el sorteo. */
    finalists: string;
}>();

const open = defineModel<boolean>('open', { required: true });
const drawing = ref(false);
const error = ref('');

// Un error de un intento anterior no debe verse al volver a abrirlo.
watch(open, (isOpen) => {
    if (isOpen && !drawing.value) error.value = '';
});

const confirm = () => {
    if (drawing.value || !props.canDraw) return;

    router.post(
        props.drawUrl,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                drawing.value = true;
                error.value = '';
            },
            onError: (errors) => {
                error.value =
                    errors.poll ?? 'No se ha podido realizar el sorteo.';
            },
            onSuccess: () => {
                open.value = false;
            },
            onFinish: () => {
                drawing.value = false;
            },
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="text-xl font-black">
                    ¿Sortear el ganador definitivo?
                </DialogTitle>
                <DialogDescription class="pt-2 text-sm leading-6">
                    Se elegirá al azar un ganador entre estos juegos.
                    {{ finalists }}. El resultado quedará registrado y no podrás
                    repetir el sorteo desde la aplicación.
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="error"
                role="alert"
                class="text-sm font-semibold text-red-700 dark:text-red-300"
            >
                {{ error }}
            </p>

            <DialogFooter class="mt-3 gap-2 sm:gap-3">
                <button
                    type="button"
                    :disabled="drawing"
                    class="min-h-11 rounded-xl border border-zinc-300 px-5 py-3 font-semibold dark:border-zinc-700"
                    @click="open = false"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    :disabled="drawing"
                    class="min-h-11 rounded-xl bg-brand px-5 py-3 font-bold text-white disabled:opacity-50"
                    @click="confirm"
                >
                    {{ drawing ? 'Realizando sorteo…' : 'Confirmar sorteo' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
