<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';

const props = defineProps<{
    meetupId: number;
    meetupName: string;
    compact?: boolean;
}>();
const open = ref(false);
const connectionError = ref('');
const cancelButton = ref<HTMLButtonElement | null>(null);
const form = useForm({ confirmation: '' });

const setOpen = (value: boolean) => {
    if (form.processing) return;
    open.value = value;
    form.reset();
    form.clearErrors();
    connectionError.value = '';
};

// Evita abrir el teclado en móvil antes de que el usuario decida escribir.
const focusCancel = (event: Event) => {
    if (!cancelButton.value) return;
    event.preventDefault();
    cancelButton.value.focus();
};

const remove = () => {
    if (form.processing || form.confirmation !== 'ELIMINAR') return;
    connectionError.value = '';
    form.delete(`/meetups/${props.meetupId}`, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
        onNetworkError: () => {
            connectionError.value =
                'No se ha podido confirmar el borrado. Comprueba el listado antes de volver a intentarlo.';
            return false;
        },
    });
};
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogTrigger as-child>
            <button
                type="button"
                :aria-label="`Eliminar definitivamente ${meetupName}`"
                :title="`Eliminar definitivamente ${meetupName}`"
                :class="
                    compact
                        ? 'size-11 shrink-0'
                        : 'min-h-11 w-full gap-2 px-3 py-2'
                "
                class="inline-flex items-center justify-center rounded-xl border border-red-300 text-sm font-bold text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40"
            >
                <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                <span v-if="!compact">Eliminar definitivamente</span>
            </button>
        </DialogTrigger>
        <DialogContent
            :show-close-button="false"
            class="max-w-[calc(100%-2rem)] gap-3 rounded-2xl p-4 sm:max-w-md sm:p-6"
            @open-auto-focus="focusCancel"
        >
            <DialogHeader>
                <DialogTitle
                    class="flex items-center gap-2 text-red-700 dark:text-red-300"
                >
                    <Trash2 class="size-5 shrink-0" aria-hidden="true" />
                    Eliminar quedada
                </DialogTitle>
                <DialogDescription class="text-left break-words">
                    Se eliminarán la quedada, las invitaciones y las respuestas.
                    Los enlaces de la quedada dejarán de funcionar. Las partidas
                    seguirán en el historial. Si alguna votación o desempate
                    tiene una partida registrada, se conservarán todas las
                    votaciones de la quedada. En caso contrario, se eliminarán.
                    Esta acción no se puede deshacer.
                </DialogDescription>
            </DialogHeader>
            <form class="min-w-0 space-y-3" @submit.prevent="remove">
                <p class="font-bold wrap-anywhere">{{ meetupName }}</p>
                <label class="block text-sm font-semibold">
                    Escribe ELIMINAR para confirmar.
                    <input
                        v-model="form.confirmation"
                        type="text"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        :disabled="form.processing"
                        placeholder="ELIMINAR"
                        class="mt-2 min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-red-500"
                    />
                </label>
                <InputError :message="form.errors.confirmation" />
                <p
                    v-if="connectionError"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ connectionError }}
                </p>
                <DialogFooter class="grid grid-cols-2 gap-2 sm:grid-cols-2">
                    <button
                        ref="cancelButton"
                        type="button"
                        :disabled="form.processing"
                        @click="setOpen(false)"
                        class="min-h-11 rounded-xl border border-input px-4 text-sm font-bold disabled:opacity-50"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="
                            form.processing || form.confirmation !== 'ELIMINAR'
                        "
                        class="min-h-11 rounded-xl bg-red-700 px-4 text-sm font-bold text-white disabled:opacity-50"
                    >
                        {{ form.processing ? 'Eliminando...' : 'Eliminar' }}
                    </button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
