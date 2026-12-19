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
import { formatPlayDate } from '@/lib/play-history';
import type { PlayHistoryPlay } from '@/types/play-history';

const open = defineModel<boolean>('open', { required: true });

defineProps<{
    play: PlayHistoryPlay | null;
    deleting: boolean;
}>();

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
                <div
                    class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                    aria-hidden="true"
                >
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                        aria-hidden="true"
                    />
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Eliminar esta partida?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Vas a eliminar la partida de
                    <strong class="font-bold text-foreground">
                        {{ play?.game.name }}
                    </strong>
                    registrada el
                    <strong class="font-bold text-foreground">
                        {{
                            play ? formatPlayDate(play.played_at) : ''
                        }} </strong
                    >.
                </DialogDescription>
            </DialogHeader>

            <div
                class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm leading-6 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
            >
                <p class="font-bold">⚠️ Esta acción no se puede deshacer.</p>

                <p class="mt-2">
                    Se eliminará este registro del historial de partidas, pero
                    el juego seguirá disponible en tu colección.
                </p>
            </div>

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
                    :disabled="deleting"
                    class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('confirm')"
                >
                    {{ deleting ? 'Eliminando...' : 'Sí, eliminar partida' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
