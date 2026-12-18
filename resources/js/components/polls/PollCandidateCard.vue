<script setup lang="ts">
import {
    BrainCog,
    BuildingComplexPlus,
    HourglassCog,
    NotebookPen,
    UsersRound,
} from '@lucide/vue';
import { ref } from 'vue';

import GameModeIcons from '@/components/GameModeIcons.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { PollCandidate } from '@/types/poll';

defineProps<{
    candidate: PollCandidate;
    /** Enlace a la ficha del juego, con la vuelta a esta votación. */
    editUrl: string;
    /** Quién lo ha propuesto desde la quedada. */
    suggestedBy: string[];
    /** Aforo incompatible al abrir la votación o al añadir un jugador. */
    incompatibility: 'opening' | 'addition' | null;
    canRemove: boolean;
    removing: boolean;
}>();

const emit = defineEmits<{ remove: [] }>();

// Si BGG no sirve la imagen, se muestra la alternativa sin icono roto.
const imageFailed = ref(false);

const modeLabel = (mode: string): string => {
    if (mode === 'competitive') {
        return 'Competitivo';
    }

    if (mode === 'cooperative') {
        return 'Cooperativo';
    }

    if (mode === 'semi_cooperative') {
        return 'Semicooperativo';
    }

    return mode;
};
</script>

<template>
    <article
        class="poll-premium-card group relative flex cursor-pointer overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 @min-[32rem]/poll:block dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
    >
        <a
            :href="editUrl"
            target="_blank"
            rel="noopener noreferrer"
            :aria-label="`Editar ${candidate.game.name} en otra pestaña`"
            class="absolute inset-0 z-10 rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-brand"
        />
        <!-- PORTADA -->

        <div
            v-if="candidate.game.image_url && !imageFailed"
            class="premium-cover relative m-3 mr-0 flex aspect-[4/5] w-20 shrink-0 items-center justify-center self-start rounded-xl p-1 @min-[32rem]/poll:m-0 @min-[32rem]/poll:aspect-[4/3] @min-[32rem]/poll:w-auto @min-[32rem]/poll:rounded-none @min-[32rem]/poll:p-3"
        >
            <img
                :src="candidate.game.image_url"
                :alt="candidate.game.name"
                class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.03]"
                loading="lazy"
                @error="imageFailed = true"
            />
        </div>

        <div
            v-else
            class="premium-cover premium-metadata m-3 mr-0 flex aspect-[4/5] w-20 shrink-0 flex-col items-center justify-center gap-2 self-start rounded-xl @min-[32rem]/poll:m-0 @min-[32rem]/poll:aspect-[4/3] @min-[32rem]/poll:w-auto @min-[32rem]/poll:rounded-none"
        >
            <span class="text-3xl" aria-hidden="true"
                ><PlayingCardsFanIcon
                    class="inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 @min-[32rem]/poll:mr-1 @min-[32rem]/poll:size-8 dark:text-violet-300"
                    aria-hidden="true"
            /></span>
            <span
                class="sr-only text-sm font-medium @min-[32rem]/poll:not-sr-only"
                >Sin portada</span
            >
        </div>

        <div class="min-w-0 flex-1 p-3 @min-[32rem]/poll:p-5">
            <h3
                class="premium-heading text-lg leading-snug font-bold @min-[32rem]/poll:text-xl"
            >
                {{ candidate.game.name }}
            </h3>
            <p
                v-if="suggestedBy.length"
                class="mt-1 text-xs font-semibold wrap-anywhere text-violet-800 dark:text-violet-200"
            >
                Propuesto por
                {{ suggestedBy.join(', ') }}
            </p>

            <p
                v-if="incompatibility === 'opening'"
                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
            >
                Aforo incompatible con el grupo actual
            </p>
            <p
                v-else-if="incompatibility === 'addition'"
                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
            >
                Aforo incompatible si añades un jugador
            </p>

            <!-- IDEALES -->

            <div
                v-if="candidate.game.ideal_player_counts.length"
                class="mt-2 flex flex-wrap gap-1.5 @min-[32rem]/poll:mt-3 @min-[32rem]/poll:gap-2"
            >
                <span
                    v-for="number in candidate.game.ideal_player_counts"
                    :key="number"
                    class="rounded-full bg-highlight px-3 py-1 text-xs font-bold text-black"
                >
                    Ideal a
                    {{ number }}
                </span>
            </div>

            <!-- DATOS -->

            <div
                class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500 @min-[32rem]/poll:mt-4 @min-[32rem]/poll:block @min-[32rem]/poll:space-y-2 dark:text-zinc-400"
            >
                <p>
                    <UsersRound
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Jugadores"
                    />
                    {{ candidate.game.min_players }}–{{
                        candidate.game.max_players
                    }}
                    jugadores
                </p>

                <p v-if="candidate.game.min_playtime !== null">
                    <HourglassCog
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Duración"
                    />
                    {{
                        candidate.game.max_playtime !== null &&
                        candidate.game.max_playtime !==
                            candidate.game.min_playtime
                            ? `${candidate.game.min_playtime}–${candidate.game.max_playtime}`
                            : candidate.game.min_playtime
                    }}
                    min
                </p>

                <p v-if="candidate.game.complexity !== null">
                    <BrainCog
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#BE185D] dark:text-[#F9A8D4]"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Complejidad"
                    />
                    {{ candidate.game.complexity }}
                    / 5
                </p>

                <p>
                    <GameModeIcons
                        :modes="[candidate.game.game_mode]"
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                    />
                    {{ modeLabel(candidate.game.game_mode) }}
                </p>
            </div>

            <!-- ================================== -->
            <!-- EXPANSIÓN PREVISTA                 -->
            <!-- ================================== -->

            <div
                v-if="candidate.expansion"
                class="mt-5 rounded-xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/30"
            >
                <p
                    class="text-sm font-bold text-brand-ink dark:text-violet-300"
                >
                    <BuildingComplexPlus
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    Expansión prevista
                </p>

                <p class="mt-1 font-semibold text-zinc-800 dark:text-zinc-100">
                    {{ candidate.expansion.name }}
                </p>
            </div>

            <!-- NOTA -->

            <div
                v-if="candidate.note"
                class="mt-4 rounded-xl bg-zinc-100 p-4 text-sm dark:bg-zinc-900"
            >
                <p class="flex items-center gap-2 font-bold">
                    <NotebookPen
                        class="size-5 shrink-0 text-highlight-ink"
                        aria-hidden="true"
                    />
                    <span>Para esta partida</span>
                </p>

                <p class="mt-1 text-zinc-600 dark:text-zinc-300">
                    {{ candidate.note }}
                </p>
            </div>

            <details
                v-if="canRemove"
                class="relative z-20 mt-4 cursor-default rounded-lg border border-red-200 px-3 text-sm text-red-700 dark:border-red-900 dark:text-red-300"
            >
                <summary
                    :aria-label="`Quitar ${candidate.game.name} del borrador`"
                    class="min-h-11 cursor-pointer py-3 font-semibold"
                >
                    Quitar del borrador
                </summary>
                <p class="pb-2">
                    Se retirará de los candidatos de esta votación.
                </p>
                <button
                    type="button"
                    :disabled="removing"
                    class="mb-3 min-h-11 rounded-lg bg-red-700 px-3 font-semibold text-white disabled:opacity-50"
                    @click="emit('remove')"
                >
                    Confirmar retirada
                </button>
            </details>
        </div>
    </article>
</template>
