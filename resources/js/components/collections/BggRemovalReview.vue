<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { BggPreview } from '@/types/collections';

type GameCandidate = BggPreview['removal_candidates'][number];
type ExpansionCandidate = BggPreview['expansion_removal_candidates'][number];

defineProps<{
    games: GameCandidate[];
    expansions: ExpansionCandidate[];
    changesBlocked: boolean;
    removingGameId: number | null;
    removingExpansionId: number | null;
    removalError: {
        kind: 'game' | 'expansion';
        id: number;
        message: string;
    } | null;
}>();

const emit = defineEmits<{
    reviewGame: [game: GameCandidate];
    reviewExpansion: [expansion: ExpansionCandidate];
}>();
</script>

<template>
    <div class="mt-4">
        <h3 class="font-bold">Revisión de posibles bajas</h3>
        <p class="premium-metadata mt-1 text-sm">
            No se ha retirado nada automáticamente. Revisa solo los elementos
            que ya no posees en BGG. Se verificarán de nuevo antes de confirmar
            cada baja.
        </p>
        <!-- JUEGOS RETIRADOS DE BGG -->
        <details
            v-if="games.length"
            class="group mt-3 rounded-xl border border-amber-500/40 bg-amber-500/5"
        >
            <summary
                class="flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 sm:p-4 [&::-webkit-details-marker]:hidden"
            >
                <span class="min-w-0 flex-1 text-sm font-bold">
                    Posibles bajas de juegos
                </span>
                <span
                    class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 tabular-nums dark:bg-amber-950 dark:text-amber-200"
                >
                    {{ games.length }}
                </span>
                <ChevronDown
                    class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </summary>
            <div class="border-t border-amber-500/30 p-3 sm:p-4">
                <p class="premium-metadata text-sm">
                    Estos juegos siguen en tu colección de Clover, pero no
                    aparecieron como propios en la última consulta de BGG.
                </p>

                <div class="mt-3 space-y-2">
                    <div
                        v-for="game in games"
                        :key="game.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900"
                    >
                        <div class="min-w-0 flex-[1_1_8rem]">
                            <p
                                class="text-sm font-semibold wrap-break-word text-zinc-900 dark:text-white"
                            >
                                {{ game.name }}
                            </p>
                            <p class="text-xs text-zinc-600 dark:text-zinc-400">
                                BGG ID: {{ game.bgg_id }}
                            </p>
                        </div>

                        <button
                            type="button"
                            :disabled="changesBlocked"
                            class="min-h-11 max-w-full shrink-0 rounded-lg border border-amber-500/60 px-3 py-2 text-sm font-semibold text-amber-800 transition hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 disabled:cursor-not-allowed disabled:opacity-50 dark:text-amber-200 dark:hover:bg-amber-950"
                            @click="emit('reviewGame', game)"
                        >
                            {{
                                removingGameId === game.id
                                    ? 'Verificando con BGG...'
                                    : 'Revisar baja'
                            }}
                        </button>
                        <p
                            v-if="
                                removalError?.kind === 'game' &&
                                removalError.id === game.id
                            "
                            :id="`bgg-removal-error-game-${game.id}`"
                            role="alert"
                            tabindex="-1"
                            class="w-full scroll-mt-24 rounded-xl border border-red-300 bg-red-50 p-3 text-sm font-semibold text-red-900 outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
                        >
                            {{ removalError.message }}
                        </p>
                    </div>
                </div>
            </div>
        </details>

        <p v-else class="mt-3 text-sm text-emerald-600 dark:text-emerald-400">
            ✓ No hay posibles bajas de juegos detectadas.
        </p>

        <!-- EXPANSIONES RETIRADAS DE BGG -->
        <details
            v-if="expansions.length"
            class="group mt-3 rounded-xl border border-amber-500/40 bg-amber-500/5"
        >
            <summary
                class="flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 sm:p-4 [&::-webkit-details-marker]:hidden"
            >
                <span class="min-w-0 flex-1 text-sm font-bold">
                    Posibles bajas de expansiones
                </span>
                <span
                    class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 tabular-nums dark:bg-amber-950 dark:text-amber-200"
                >
                    {{ expansions.length }}
                </span>
                <ChevronDown
                    class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </summary>
            <div class="border-t border-amber-500/30 p-3 sm:p-4">
                <p class="premium-metadata text-sm">
                    Estas expansiones siguen en tu colección de Clover, pero no
                    aparecieron como propias en la última consulta de BGG.
                </p>

                <div class="mt-3 space-y-2">
                    <div
                        v-for="expansion in expansions"
                        :key="expansion.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900"
                    >
                        <div class="min-w-0 flex-[1_1_8rem]">
                            <p class="text-sm font-semibold wrap-break-word">
                                {{ expansion.name }}
                            </p>

                            <p class="text-xs text-zinc-500">
                                BGG ID: {{ expansion.bgg_id }}
                            </p>
                        </div>

                        <button
                            type="button"
                            :disabled="changesBlocked"
                            class="min-h-11 max-w-full shrink-0 rounded-lg border border-amber-500/60 px-3 py-2 text-sm font-semibold text-amber-800 transition hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 disabled:cursor-not-allowed disabled:opacity-50 dark:text-amber-200 dark:hover:bg-amber-950"
                            @click="emit('reviewExpansion', expansion)"
                        >
                            {{
                                removingExpansionId === expansion.id
                                    ? 'Verificando con BGG...'
                                    : 'Revisar baja'
                            }}
                        </button>
                        <p
                            v-if="
                                removalError?.kind === 'expansion' &&
                                removalError.id === expansion.id
                            "
                            :id="`bgg-removal-error-expansion-${expansion.id}`"
                            role="alert"
                            tabindex="-1"
                            class="w-full scroll-mt-24 rounded-xl border border-red-300 bg-red-50 p-3 text-sm font-semibold text-red-900 outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
                        >
                            {{ removalError.message }}
                        </p>
                    </div>
                </div>
            </div>
        </details>

        <p v-else class="mt-4 text-sm text-emerald-600 dark:text-emerald-400">
            ✓ No hay bajas de expansiones pendientes.
        </p>

        <p class="premium-metadata mt-3 text-xs">
            Las fichas, otras colecciones y el historial se conservan al
            confirmar una baja.
        </p>
    </div>
</template>
