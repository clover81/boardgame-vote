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
    /** Dirección para cerrar, con la vuelta a la quedada o la lista. */
    closeUrl: string;
    canClose: boolean;
    /** Se están recargando los votos al abrir el diálogo. */
    refreshing: boolean;
    pendingCount: number;
    /** Dónde dejar el foco al cerrar el diálogo. */
    returnFocusTo: () => HTMLElement | null;
}>();

const open = defineModel<boolean>('open', { required: true });
const closing = defineModel<boolean>('closing', { required: true });
const error = ref('');

watch(open, (isOpen) => {
    if (isOpen) error.value = '';
});

const restoreFocus = (event: Event) => {
    const target = props.returnFocusTo();
    if (!target) return;

    event.preventDefault();
    target.focus();
};

const confirm = () => {
    if (closing.value || props.refreshing || !props.canClose) {
        return;
    }

    router.patch(
        props.closeUrl,
        {},
        {
            preserveScroll: true,

            onStart: () => {
                error.value = '';
                closing.value = true;
            },

            onError: (errors) => {
                error.value =
                    errors.poll ?? 'No se ha podido cerrar la votación.';
            },

            onSuccess: () => {
                open.value = false;
            },

            onFinish: () => {
                closing.value = false;
            },
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md" @close-auto-focus="restoreFocus">
            <DialogHeader>
                <div
                    class="mx-auto mb-1 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl sm:mx-0 sm:mb-3 dark:bg-purple-950"
                    aria-hidden="true"
                >
                    🗳️
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Cerrar la votación?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Confirma que quieres finalizar la votación y mostrar sus
                    resultados.
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="refreshing"
                role="status"
                class="text-sm font-semibold text-zinc-600 dark:text-zinc-300"
            >
                Comprobando los votos recibidos…
            </p>

            <!-- TODAVÍA QUEDAN PERSONAS POR VOTAR -->
            <div
                v-else-if="pendingCount > 0"
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <p class="font-bold">⚠️ Hay votos pendientes</p>

                <p class="mt-2">
                    Todavía
                    {{
                        pendingCount === 1
                            ? 'falta 1 persona'
                            : `faltan ${pendingCount} personas`
                    }}
                    por votar.
                </p>

                <p class="mt-2">
                    Si cierras ahora la votación, esas personas ya no podrán
                    participar.
                </p>
            </div>

            <!-- TODOS HAN VOTADO -->
            <div
                v-else
                class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm leading-6 text-purple-900 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-200"
            >
                <p class="font-bold">✓ ¡Todos han votado!</p>

                <p class="mt-2">
                    Puedes cerrar la votación para conocer los resultados.
                </p>
            </div>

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
                    :disabled="closing"
                    class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    @click="open = false"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    :disabled="!canClose || closing || refreshing"
                    class="rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                    @click="confirm"
                >
                    {{ closing ? 'Cerrando...' : 'Cerrar votación' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
