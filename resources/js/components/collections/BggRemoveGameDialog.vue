<script setup lang="ts">
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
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
    blocked: boolean;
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
                    class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl dark:bg-purple-950"
                    aria-hidden="true"
                >
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                        aria-hidden="true"
                    />
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Quitar este juego de tu colección?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Vas a retirar
                    <strong class="font-bold text-foreground">
                        {{ name }}
                    </strong>
                    de tu colección en esta aplicación.
                </DialogDescription>
            </DialogHeader>

            <div
                class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm leading-6 text-purple-900 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-200"
            >
                <p class="font-bold">✓ No perderás los datos del juego.</p>

                <p class="mt-2">
                    Su ficha, partidas registradas y datos de votaciones se
                    conservarán.
                </p>

                <p class="mt-2">
                    Sus expansiones seguirán en tu colección: si aún las tienes
                    en BGG quedarán pendientes de su juego base; si no, podrás
                    retirarlas desde la revisión de bajas.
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
                    :disabled="blocked"
                    class="rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                    @click="$emit('confirm')"
                >
                    Sí, quitar juego
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
