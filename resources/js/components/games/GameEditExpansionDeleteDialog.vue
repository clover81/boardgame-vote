<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{
    expansionName?: string;
    deleting: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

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
                    <BuildingComplexPlus
                        class="inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                </div>

                <DialogTitle class="text-xl font-black">
                    ¿Eliminar esta expansión?
                </DialogTitle>

                <DialogDescription class="pt-2 text-sm leading-6">
                    Vas a eliminar
                    <strong class="font-bold text-foreground">
                        {{ expansionName }}
                    </strong>
                    del catálogo del juego en todas tus colecciones.
                </DialogDescription>
            </DialogHeader>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <p class="font-bold">⚠️ Esta acción no se puede deshacer.</p>

                <p class="mt-2">
                    Solo se puede eliminar si no tiene partidas registradas. Si
                    las tiene, desactívala: dejará de ofrecerse en partidas
                    nuevas y conservará su historial y sus puntuaciones. Si otra
                    cuenta la utiliza, el borrado se bloqueará.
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
                    class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:opacity-50"
                    @click="emit('confirm')"
                >
                    {{ deleting ? 'Eliminando...' : 'Sí, eliminar expansión' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
