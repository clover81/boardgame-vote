<script setup lang="ts">
import { ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

/* Confirmación breve para acciones que no se deshacen (cancelar, eliminar). */
const props = defineProps<{
    label: string;
    title: string;
    description: string;
    confirm: string;
    danger?: boolean;
    iconOnly?: boolean;
}>();
const emit = defineEmits<{ confirmed: [] }>();
const open = ref(false);

function accept() {
    open.value = false;
    emit('confirmed');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <button
                type="button"
                class="min-h-11 rounded-xl text-sm font-bold"
                :aria-label="label"
                :class="[
                    iconOnly
                        ? 'inline-flex size-11 items-center justify-center'
                        : 'px-3',
                    props.danger
                        ? 'border border-red-300 text-red-700 dark:border-red-900 dark:text-red-300'
                        : 'premium-outline',
                ]"
            >
                <slot>{{ label }}</slot>
            </button>
        </DialogTrigger>
        <DialogContent
            :show-close-button="false"
            class="max-w-[calc(100%-2rem)] gap-3 rounded-2xl p-4 sm:max-w-md sm:p-6"
        >
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription class="text-left">{{
                    description
                }}</DialogDescription>
            </DialogHeader>
            <DialogFooter class="flex-row gap-2 sm:justify-end">
                <button
                    type="button"
                    class="premium-outline min-h-11 flex-1 rounded-xl px-3 text-sm font-bold sm:flex-none"
                    @click="open = false"
                >
                    Volver
                </button>
                <button
                    type="button"
                    class="min-h-11 flex-1 rounded-xl px-3 text-sm font-black sm:flex-none"
                    :class="
                        danger
                            ? 'bg-red-700 text-white hover:bg-red-800'
                            : 'premium-primary'
                    "
                    @click="accept"
                >
                    {{ confirm }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
