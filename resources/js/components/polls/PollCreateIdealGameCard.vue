<script setup lang="ts">
import {
    BrainCog,
    BuildingComplexPlus,
    CalendarHeart,
    HourglassCog,
    UsersRound,
    Heart,
} from '@lucide/vue';
import { computed } from 'vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { formatPlayDate, revealCandidateOptions } from '@/lib/poll-create';
import { pollWishlistInterestText } from '@/lib/poll-game-sort';
import type {
    PollCreateGame,
    PollCreateWishlistInterest,
} from '@/types/poll-create';

const props = defineProps<{
    game: PollCreateGame;
    coverBroken: boolean;
    suggestedBy?: string[];
    recommendation: string | null;
    wishlist?: PollCreateWishlistInterest | null;
    expansionError?: string;
}>();

const emit = defineEmits<{
    coverError: [];
}>();

const candidateIds = defineModel<number[]>('candidateIds', { required: true });
const expansionId = defineModel<number | null | undefined>('expansionId');
const note = defineModel<string | undefined>('note');

const selected = computed(() => candidateIds.value.includes(props.game.id));
</script>

<template>
    <article
        class="group relative flex min-w-0 items-start self-start overflow-hidden rounded-2xl border-2 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 dark:hover:border-violet-400"
        :class="
            selected
                ? 'border-brand bg-violet-50/60 shadow-lg ring-2 shadow-violet-500/15 ring-brand/40 dark:border-violet-400 dark:bg-violet-950/20 dark:ring-violet-400/30'
                : 'border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900'
        "
    >
        <!-- PORTADA -->

        <div
            v-if="game.image_url && !coverBroken"
            class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden bg-zinc-100 p-2 sm:h-40 sm:w-28 dark:bg-zinc-800"
        >
            <img
                :src="game.image_url"
                :alt="game.name"
                loading="lazy"
                class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-105"
                @error="emit('coverError')"
            />
        </div>

        <div
            v-else
            class="flex h-28 w-20 shrink-0 items-center justify-center bg-zinc-100 px-2 text-center text-xs text-zinc-400 sm:h-40 sm:w-28 dark:bg-zinc-800 dark:text-zinc-500"
        >
            Sin portada
        </div>

        <div class="min-w-0 flex-1 p-3 sm:p-4">
            <!-- SELECCIÓN -->

            <label class="flex cursor-pointer items-center gap-3">
                <input
                    v-model="candidateIds"
                    type="checkbox"
                    :value="game.id"
                    @change="revealCandidateOptions"
                    class="h-5 w-5 accent-brand"
                />

                <span
                    class="min-w-0 text-base leading-snug font-bold break-words sm:text-lg"
                >
                    {{ game.name }}
                </span>
            </label>

            <p
                v-if="suggestedBy?.length"
                class="mt-2 flex items-start gap-2 rounded-lg bg-violet-50 px-2.5 py-1.5 text-xs font-semibold wrap-anywhere text-violet-900 dark:bg-violet-950/40 dark:text-violet-200"
            >
                <span
                    class="shrink-0 rounded-full bg-violet-600 px-1.5 py-0.5 text-[11px] leading-none font-black text-white tabular-nums dark:bg-violet-300 dark:text-violet-950"
                    :aria-label="`${suggestedBy.length} ${suggestedBy.length === 1 ? 'propuesta' : 'propuestas'}`"
                    >{{ suggestedBy.length }}</span
                >
                <span>
                    Propuesto por
                    {{ suggestedBy.join(', ') }}
                </span>
            </p>

            <!-- Corazón de «Me apetece jugar»: listas compartidas, distinto de
                 las propuestas para esta sesión. -->
            <p
                v-if="wishlist"
                class="mt-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-bold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                :title="pollWishlistInterestText(wishlist)"
                data-wishlist-interest
            >
                <Heart
                    class="size-3.5 shrink-0 fill-current text-brand-ink"
                    :stroke-width="2.2"
                    aria-hidden="true"
                />
                <span aria-hidden="true"
                    >{{ wishlist.interested }} de {{ wishlist.shared }}
                    {{ wishlist.shared === 1 ? 'lista' : 'listas' }}</span
                >
                <span class="sr-only">{{
                    pollWishlistInterestText(wishlist)
                }}</span>
            </p>

            <p
                v-if="recommendation !== null"
                class="mt-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300"
            >
                {{ recommendation }}
            </p>

            <span
                v-if="selected"
                class="mt-2 inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white shadow-sm shadow-violet-500/30 dark:bg-violet-400 dark:text-zinc-950"
            >
                <span aria-hidden="true">✓</span>
                Seleccionado
            </span>

            <!-- DATOS -->

            <div
                class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400"
            >
                <span>
                    <UsersRound
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Jugadores"
                    />
                    {{ game.min_players }}–{{ game.max_players }}
                </span>

                <span v-if="game.min_playtime">
                    <HourglassCog
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Duración"
                    />
                    {{ game.min_playtime }}

                    <template
                        v-if="
                            game.max_playtime &&
                            game.max_playtime !== game.min_playtime
                        "
                    >
                        –{{ game.max_playtime }}
                    </template>

                    min
                </span>

                <span v-if="game.complexity !== null">
                    <BrainCog
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#BE185D] dark:text-[#F9A8D4]"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Complejidad"
                    />
                    {{ game.complexity }}/5
                </span>
            </div>

            <!-- HISTORIAL -->

            <div class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800">
                <p
                    v-if="game.total_plays === 0"
                    class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                >
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                        aria-hidden="true"
                    />
                    Nunca jugado
                </p>

                <div v-else class="space-y-1 text-sm">
                    <p class="font-bold text-brand-ink dark:text-highlight-ink">
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                        {{ game.total_plays }}
                        {{ game.total_plays === 1 ? 'partida' : 'partidas' }}
                    </p>

                    <p
                        v-if="game.last_played_at"
                        class="text-zinc-500 dark:text-zinc-400"
                    >
                        <CalendarHeart
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                            :stroke-width="2.2"
                            aria-hidden="true"
                        />
                        Última:
                        {{ formatPlayDate(game.last_played_at) }}
                    </p>
                </div>
            </div>

            <!-- ================================== -->
            <!-- INFORMACIÓN DEL CANDIDATO          -->
            <!-- ================================== -->

            <div
                v-if="selected"
                data-candidate-options
                class="mt-5 space-y-4 border-t border-zinc-200 pt-4 dark:border-zinc-700"
            >
                <!-- EXPANSIÓN -->

                <div v-if="game.expansions.length">
                    <label class="text-sm font-semibold">
                        <BuildingComplexPlus
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        Expansión prevista
                        <span
                            class="font-normal text-zinc-500 dark:text-zinc-400"
                        >
                            (opcional)
                        </span>
                    </label>

                    <select
                        v-model="expansionId"
                        class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                    >
                        <option :value="null">No especificar</option>

                        <option
                            v-for="expansion in game.expansions"
                            :key="expansion.id"
                            :value="expansion.id"
                        >
                            {{ expansion.name }}
                        </option>
                    </select>

                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                        Se mostrará como información en la votación. Al
                        registrar la partida podrás cambiarla.
                    </p>

                    <p
                        v-if="expansionError"
                        class="mt-2 text-sm text-red-700 dark:text-red-400"
                    >
                        {{ expansionError }}
                    </p>
                </div>

                <!-- La nota es opcional: no ocupar espacio hasta que se necesite.
                     Al cerrar, v-model conserva su contenido en el formulario. -->
                <details
                    class="group rounded-xl border border-zinc-200 bg-zinc-50/70 dark:border-zinc-700 dark:bg-zinc-800/40"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-sm font-semibold text-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 [&::-webkit-details-marker]:hidden"
                    >
                        <span
                            >Información para esta partida
                            <span
                                class="font-normal text-zinc-500 dark:text-zinc-400"
                                >(opcional)</span
                            ></span
                        >
                        <span class="flex shrink-0 items-center gap-2">
                            <span
                                v-if="note?.trim()"
                                class="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-800 dark:bg-violet-900/60 dark:text-violet-200"
                                >Nota añadida</span
                            >
                            <span
                                aria-hidden="true"
                                class="transition-transform group-open:rotate-180"
                                >⌄</span
                            >
                        </span>
                    </summary>
                    <div class="px-3 pb-3">
                        <textarea
                            v-model="note"
                            :aria-label="`Información opcional para ${game.name}`"
                            rows="2"
                            class="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                            placeholder="Ej: Podemos jugar el escenario avanzado..."
                        ></textarea>
                    </div>
                </details>
            </div>
        </div>
    </article>
</template>
