<script setup lang="ts">
import type { PollCreateGame } from '@/types/poll-create';

defineProps<{
    processing: boolean;
    games: PollCreateGame[];
    playerCount: number;
    selectedCollectionIds: number[];
}>();

const emit = defineEmits<{
    remove: [gameId: number, event: MouseEvent];
}>();
</script>

<template>
    <div
        :inert="processing"
        role="status"
        class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950 sm:p-5 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100"
    >
        <p class="font-bold">
            Hay {{ games.length }}
            {{
                games.length === 1
                    ? 'juego seleccionado que necesita revisión'
                    : 'juegos seleccionados que necesitan revisión'
            }}.
        </p>

        <p class="mt-2 text-sm leading-6">
            No hemos eliminado ninguno. Sus notas y expansiones siguen guardadas
            en este formulario. Puedes ajustar jugadores o colecciones para
            recuperarlos, o quitarlos manualmente.
        </p>

        <ul class="mt-3 space-y-2">
            <li
                v-for="game in games"
                :key="game.id"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white/80 p-3 dark:border-amber-900 dark:bg-zinc-900"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold break-words">
                        {{ game.name }}
                    </p>

                    <p class="mt-1 text-xs">
                        {{
                            playerCount < 2
                                ? 'Selecciona al menos dos jugadores.'
                                : !game.collection_ids.some((id) =>
                                        selectedCollectionIds.includes(id),
                                    )
                                  ? 'Fuera de las colecciones seleccionadas.'
                                  : 'No compatible con el número actual de jugadores.'
                        }}
                    </p>
                </div>

                <button
                    type="button"
                    class="min-h-11 shrink-0 rounded-xl border border-amber-400 px-4 py-2 text-sm font-bold hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 dark:hover:bg-amber-900/40"
                    @click="emit('remove', game.id, $event)"
                >
                    Quitar
                </button>
            </li>
        </ul>

        <p class="mt-3 text-sm font-semibold">
            Resuelve estas incompatibilidades antes de crear la votación.
        </p>
    </div>
</template>
