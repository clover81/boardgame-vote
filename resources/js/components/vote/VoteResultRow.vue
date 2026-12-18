<script setup lang="ts">
import { BuildingComplexPlus, CircleStar, Medal } from '@lucide/vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { VoteExpansion, VoteResult } from '@/types/vote';

defineProps<{
    result: VoteResult;
    expansion: VoteExpansion | null;
    coverBroken: boolean;
    /** Desglose de primeras y segundas (y terceras) opciones. */
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
    /** «punto», «votos»…, según la puntuación. */
    unit: string;
}>();

const emit = defineEmits<{ coverError: [] }>();
</script>

<template>
    <article
        class="group flex min-w-0 items-center gap-2 rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm transition-[border-color,box-shadow,transform] duration-200 hover:border-violet-400 hover:shadow-[0_12px_30px_rgba(82,0,255,0.10)] motion-safe:hover:-translate-y-0.5 sm:gap-4 sm:p-5"
    >
        <!-- POSICIÓN -->

        <div
            class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-black sm:size-14 sm:text-xl"
            :class="{
                'bg-highlight text-black': result.is_winner,

                'bg-orange-100 text-orange-800': result.is_top_tie,

                'bg-zinc-100 text-zinc-700':
                    !result.is_winner && !result.is_top_tie,
            }"
        >
            <span v-if="result.is_winner">
                <span class="sr-only">Primera posición, ganador</span>
                <Medal
                    class="inline-block size-4 text-brand-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
            </span>

            <span v-else-if="result.is_top_tie">
                <span class="sr-only">Empate en primera posición</span>
                <CircleStar
                    class="inline-block size-4 text-brand-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
            </span>

            <span v-else>
                <span class="sr-only">Posición </span>
                {{ result.rank }}
            </span>
        </div>

        <!-- PORTADA -->

        <img
            v-if="result.game.image_url && !coverBroken"
            :src="result.game.image_url"
            :alt="`Portada de ${result.game.name}`"
            loading="lazy"
            class="h-14 w-10 shrink-0 rounded-lg bg-zinc-100 object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.04] sm:h-20 sm:w-16"
            @error="emit('coverError')"
        />
        <div
            v-else
            class="flex h-14 w-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-lg sm:h-20 sm:w-16"
            role="img"
            :aria-label="`Sin portada de ${result.game.name}`"
        >
            <PlayingCardsFanIcon
                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-700"
                aria-hidden="true"
            />
        </div>

        <!-- INFO -->

        <div class="min-w-0 flex-1">
            <h3
                class="text-base leading-snug font-bold wrap-anywhere sm:text-lg"
            >
                {{ result.game.name }}
            </h3>

            <p v-if="expansion" class="mt-1 text-sm font-bold text-brand-ink">
                <BuildingComplexPlus
                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                {{ expansion.name }}
            </p>

            <p
                v-if="needsSecondChoice"
                class="mt-1 flex flex-wrap gap-x-2 gap-y-1 text-xs text-zinc-600 sm:text-sm"
            >
                <span class="whitespace-nowrap"
                    >{{ result.first_votes }}
                    {{
                        result.first_votes === 1 ? 'primera' : 'primeras'
                    }}</span
                >
                <span class="whitespace-nowrap"
                    >{{ result.second_votes }}
                    {{
                        result.second_votes === 1 ? 'segunda' : 'segundas'
                    }}</span
                >
                <span v-if="needsThirdChoice" class="whitespace-nowrap"
                    >{{ result.third_votes }}
                    {{
                        result.third_votes === 1 ? 'tercera' : 'terceras'
                    }}</span
                >
            </p>
        </div>

        <!-- PUNTOS -->

        <div class="shrink-0 text-right">
            <p class="text-xl font-black text-brand-ink sm:text-3xl">
                {{ result.points }}
            </p>

            <p class="text-xs text-zinc-500">
                {{ unit }}
            </p>
        </div>
    </article>
</template>
