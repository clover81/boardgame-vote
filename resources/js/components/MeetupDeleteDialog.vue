<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import {
    Dialog, DialogTrigger, DialogContent, DialogHeader,
    DialogTitle, DialogDescription, DialogFooter,
} from '@/components/ui/dialog';

const props = defineProps<{ meetupId: number; meetupName: string }>();
const open = ref(false);
const form = useForm({ confirmation: '' });

const setOpen = (value: boolean) => {
    if (form.processing) return;
    open.value = value;
    form.reset();
    form.clearErrors();
};

const remove = () => {
    if (form.processing || form.confirmation !== 'ELIMINAR') return;
    form.delete(`/meetups/${props.meetupId}`, {
        preserveScroll: true,
        onSuccess: () => { open.value = false; form.reset(); },
    });
};
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogTrigger as-child>
            <button type="button"
                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-red-300 px-3 py-2 text-sm font-bold text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40">
                <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                Eliminar definitivamente
            </button>
        </DialogTrigger>
        <DialogContent class="w-[calc(100%-2rem)] max-w-md rounded-2xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-red-700 dark:text-red-300">
                    <Trash2 class="size-5 shrink-0" aria-hidden="true" />
                    Eliminar partida organizada
                </DialogTitle>
                <DialogDescription class="break-words text-left">
                    Se eliminarán las invitaciones, las respuestas y la organización de esta partida. Los enlaces dejarán de funcionar. Las votaciones asociadas y las partidas jugadas se conservarán.
                </DialogDescription>
            </DialogHeader>
            <form class="min-w-0 space-y-4" @submit.prevent="remove">
                <p class="wrap-anywhere font-bold">{{ meetupName }}</p>
                <label class="block text-sm font-semibold">
                    Escribe ELIMINAR para confirmar.
                    <input v-model="form.confirmation" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
                        :disabled="form.processing" placeholder="ELIMINAR"
                        class="mt-2 min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-red-500" />
                </label>
                <InputError :message="form.errors.confirmation" />
                <DialogFooter class="gap-2">
                    <button type="button" :disabled="form.processing" @click="setOpen(false)"
                        class="min-h-11 rounded-xl border border-input px-4 text-sm font-bold disabled:opacity-50">Cancelar</button>
                    <button type="submit" :disabled="form.processing || form.confirmation !== 'ELIMINAR'"
                        class="min-h-11 rounded-xl bg-red-700 px-4 text-sm font-bold text-white disabled:opacity-50">
                        {{ form.processing ? 'Eliminando...' : 'Eliminar' }}
                    </button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
