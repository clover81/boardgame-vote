<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { PollExpansion, PollResult } from '@/types/poll';

const props = defineProps<{
    result: PollResult;
    /** Expansión prevista para este candidato, si la hay. */
    expansion: PollExpansion | null;
    /** Ficha del juego, con la vuelta a esta votación. */
    gameUrl: string;
    /** Votación por preferencias: se desglosan primeras y segundas. */
    showPreferences: boolean;
    showThirdVotes: boolean;
    /** Un voto por persona: se cuentan votos en lugar de puntos. */
    countsVotes: boolean;
}>();

// Si BGG no sirve la imagen, se muestra la alternativa sin icono roto.
const imageFailed = ref(false);

const pointsLabel = computed(() =>
    props.countsVotes
        ? props.result.points === 1
            ? 'voto'
            : 'votos'
        : 'puntos',
);
</script>

<template>
    <article
        class="poll-premium-card group flex flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 max-sm:grid max-sm:grid-cols-[2.5rem_4rem_minmax(0,1fr)] max-sm:items-center max-sm:gap-3 max-sm:p-3 sm:flex-row sm:items-center dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
    >
        <!-- POSICIÓN -->

        <div
            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full text-xl font-black max-sm:h-10 max-sm:w-10 max-sm:text-base"
            :class="{
                'bg-highlight text-black': result.is_winner,

                'bg-orange-100 text-orange-800': result.is_top_tie,

                'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200':
                    !result.is_winner && !result.is_top_tie,
            }"
        >
            <span v-if="result.is_winner"> 🥇 </span>

            <span v-else-if="result.is_top_tie"> 🤝 </span>

            <span v-else>
                {{ result.rank }}
            </span>
        </div>

        <!-- PORTADA -->

        <div
            class="premium-cover h-24 w-24 shrink-0 overflow-hidden rounded-xl max-sm:h-20 max-sm:w-16"
        >
            <img
                v-if="result.game.image_url && !imageFailed"
                :src="result.game.image_url"
                :alt="result.game.name"
                class="h-full w-full object-contain p-1 transition-transform duration-300 motion-safe:group-hover:scale-[1.04]"
                loading="lazy"
                @error="imageFailed = true"
            />

            <div
                v-else
                class="flex h-full flex-col items-center justify-center gap-1 text-xs text-zinc-500 dark:text-zinc-400"
            >
                <span aria-hidden="true"
                    ><PlayingCardsFanIcon
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                        aria-hidden="true"
                /></span>
                <span>Sin portada</span>
            </div>
        </div>

        <!-- INFO -->

        <div class="flex-1 max-sm:min-w-0">
            <h3 class="text-lg font-bold max-sm:text-base max-sm:leading-snug">
                <Link
                    :href="gameUrl"
                    class="rounded text-zinc-900 transition-colors hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                >
                    {{ result.game.name }}
                </Link>
            </h3>

            <p
                v-if="expansion"
                class="mt-1 text-sm font-semibold text-brand-ink dark:text-violet-300"
            >
                <BuildingComplexPlus
                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                {{ expansion.name }}
            </p>

            <p
                v-if="showPreferences"
                class="mt-2 text-sm text-zinc-500 max-sm:mt-1 max-sm:text-xs dark:text-zinc-400"
            >
                🥇
                {{ result.first_votes }}
                primeras · 🥈
                {{ result.second_votes }}
                segundas
                <template v-if="showThirdVotes">
                    · 🥉 {{ result.third_votes }} terceras
                </template>
            </p>

            <!-- En móvil, los puntos acompañan al título en vez de ocupar otra fila. -->
            <p class="mt-1 flex items-baseline gap-1.5 sm:hidden">
                <span
                    class="text-xl font-black text-brand-ink dark:text-highlight-ink"
                    >{{ result.points }}</span
                >
                <span
                    class="text-xs font-semibold text-zinc-500 dark:text-zinc-400"
                    >{{ pointsLabel }}</span
                >
            </p>
        </div>

        <!-- PUNTOS -->

        <div class="max-sm:hidden sm:text-right">
            <p
                class="text-3xl font-black text-brand-ink dark:text-highlight-ink"
            >
                {{ result.points }}
            </p>

            <p class="text-xs font-semibold text-zinc-500 dark:text-zinc-400">
                {{ pointsLabel }}
            </p>
        </div>
    </article>
</template>
