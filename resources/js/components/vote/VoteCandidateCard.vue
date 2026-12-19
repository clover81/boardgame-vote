<script setup lang="ts">
import {
    BrainCog,
    BuildingComplexPlus,
    HourglassCog,
    LibraryBig,
    Link as ChainIcon,
    NotebookPen,
    UsersRound,
} from '@lucide/vue';
import GameModeIcons from '@/components/GameModeIcons.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import { playerMeepleColor } from '@/lib/player-colors';
import {
    externalUrl,
    formatDate,
    formatPlayerRange,
    formatPlaytime,
    gameModeLabel,
    gameModesFor,
    publicPlayerNameColor,
} from '@/lib/vote-format';
import type { VoteCandidate } from '@/types/vote';

defineProps<{
    candidate: VoteCandidate;
    isFirst: boolean;
    isSecond: boolean;
    isThird: boolean;
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
    processing: boolean;
    coverBroken: boolean;
    showConfirmShortcut: boolean;
    pointsLabel: (position: 1 | 2 | 3) => string;
    participantColor: (participantId: number) => string | null;
}>();

const emit = defineEmits<{
    coverError: [];
    selectFirst: [];
    selectSecond: [];
    selectThird: [];
    goToConfirmation: [];
}>();
</script>

<template>
    <article
        class="group flex min-w-0 flex-col overflow-hidden rounded-2xl border-2 bg-white shadow-sm transition-[border-color,box-shadow,transform] duration-200 hover:shadow-[0_12px_30px_rgba(82,0,255,0.12)] motion-safe:hover:-translate-y-0.5"
        :class="{
            'border-[#7aa600] ring-2 ring-highlight/70': isFirst,
            'border-[#FF6B00] ring-2 ring-[#FF6B00]/30': isSecond,
            'border-sky-500 ring-2 ring-sky-200': isThird,
            'border-zinc-200 hover:border-violet-400 hover:ring-2 hover:ring-violet-500/15':
                !isFirst && !isSecond && !isThird,
        }"
    >
        <!-- Una portada pequeña y completa, también en móvil. -->
        <div
            class="flex min-w-0 flex-wrap gap-3 p-3 sm:flex-nowrap sm:gap-4 sm:p-4 lg:min-h-[14.25rem]"
        >
            <div
                class="flex h-32 w-24 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1.5 shadow-inner sm:h-44 sm:w-32"
            >
                <img
                    v-if="candidate.game.image_url && !coverBroken"
                    :src="candidate.game.image_url"
                    :alt="`Portada de ${candidate.game.name}`"
                    loading="lazy"
                    class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.04]"
                    @error="emit('coverError')"
                />
                <span v-else class="text-center text-xs text-zinc-600"
                    ><PlayingCardsFanIcon
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-700"
                        aria-hidden="true"
                    />
                    Sin portada</span
                >
            </div>

            <div class="min-w-[9rem] flex-1">
                <div class="mb-2 min-h-7">
                    <span
                        v-if="isFirst"
                        class="inline-block rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-black"
                    >
                        {{ needsSecondChoice ? 'Primera opción' : 'Mi voto' }}
                    </span>
                    <span
                        v-else-if="isSecond"
                        class="inline-block rounded-full bg-orange-100 px-2.5 py-1 text-xs font-black text-orange-900"
                    >
                        Segunda opción
                    </span>
                    <span
                        v-else-if="isThird"
                        class="inline-block rounded-full bg-sky-100 px-2.5 py-1 text-xs font-black text-sky-900"
                    >
                        Tercera opción
                    </span>
                </div>

                <h2
                    class="text-lg leading-snug font-black break-words sm:text-xl lg:min-h-[3.5rem]"
                >
                    {{ candidate.game.name }}
                </h2>

                <div
                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600 sm:text-sm"
                >
                    <span
                        ><UsersRound
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Jugadores"
                        />
                        {{ formatPlayerRange(candidate.game) }}</span
                    >
                    <span
                        v-if="
                            candidate.game.min_playtime ||
                            candidate.game.max_playtime
                        "
                    >
                        <HourglassCog
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8]"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Duración"
                        />
                        {{ formatPlaytime(candidate.game) }}
                    </span>
                    <span
                        v-if="candidate.game.complexity !== null"
                        class="inline-flex items-center gap-1 whitespace-nowrap"
                        title="Complejidad sobre 5"
                    >
                        <BrainCog
                            class="size-4 shrink-0 text-pink-600"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        <span class="sr-only">Complejidad: </span>
                        <span>{{ candidate.game.complexity }}/5</span>
                    </span>
                    <span
                        ><GameModeIcons
                            :modes="gameModesFor(candidate.game)"
                            tone="deep"
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                        />
                        {{ gameModeLabel(candidate.game) }}</span
                    >
                </div>

                <div
                    v-if="candidate.game.ideal_player_counts.length"
                    class="mt-2 flex flex-wrap gap-1.5"
                >
                    <span
                        v-for="number in candidate.game.ideal_player_counts"
                        :key="number"
                        class="rounded-full bg-lime-100 px-2 py-1 text-xs font-semibold text-lime-900"
                    >
                        Ideal a {{ number }}
                    </span>
                </div>
            </div>
        </div>

        <!-- La expansión prevista es información, no un candidato independiente. -->
        <p
            v-if="candidate.expansion"
            class="mx-3 mb-3 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900 sm:mx-4"
        >
            <BuildingComplexPlus
                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                :stroke-width="2"
                aria-hidden="true"
            />
            Con expansión:
            <strong>{{ candidate.expansion.name }}</strong>
        </p>

        <div
            v-if="candidate.note"
            class="mx-3 mb-3 rounded-xl border border-violet-100 bg-violet-50/60 p-3 text-sm sm:mx-4"
        >
            <p class="mb-1 flex items-center gap-1.5 font-bold text-zinc-900">
                <NotebookPen
                    class="size-4 shrink-0 text-brand-ink"
                    aria-hidden="true"
                />
                Para esta partida
            </p>
            <p class="break-words whitespace-pre-line text-zinc-700">
                {{ candidate.note }}
            </p>
        </div>

        <!-- Los botones quedan antes de las secciones secundarias. -->
        <div
            class="grid gap-2 px-3 pb-3 sm:px-4"
            :class="
                needsThirdChoice
                    ? 'grid-cols-3'
                    : needsSecondChoice
                      ? 'grid-cols-2'
                      : 'grid-cols-1'
            "
        >
            <button
                type="button"
                :disabled="processing"
                :aria-pressed="isFirst"
                class="min-h-14 rounded-xl border-2 px-2 py-3 text-center text-sm font-bold transition-[background-color,border-color,box-shadow,transform] duration-200 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none enabled:hover:shadow-sm disabled:cursor-wait disabled:opacity-75 motion-safe:enabled:hover:-translate-y-0.5 motion-safe:enabled:active:scale-[0.98] sm:text-base"
                :class="
                    isFirst
                        ? 'border-[#9bcb00] bg-highlight text-black'
                        : 'border-zinc-200 bg-white text-zinc-900 enabled:hover:border-[#9bcb00] enabled:hover:bg-lime-50'
                "
                @click="emit('selectFirst')"
            >
                <span class="block text-xs leading-tight font-bold sm:text-sm">
                    {{ needsSecondChoice ? '1.ª opción' : 'Mi voto' }}
                    <span class="sr-only">para {{ candidate.game.name }}</span>
                </span>
                <span
                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                >
                    {{ pointsLabel(1) }}
                </span>
            </button>
            <button
                v-if="needsSecondChoice"
                type="button"
                :disabled="processing"
                :aria-pressed="isSecond"
                class="min-h-14 rounded-xl border-2 px-2 py-3 text-center text-sm font-bold transition-[background-color,border-color,box-shadow,transform] duration-200 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none enabled:hover:shadow-sm disabled:cursor-wait disabled:opacity-75 motion-safe:enabled:hover:-translate-y-0.5 motion-safe:enabled:active:scale-[0.98] sm:text-base"
                :class="
                    isSecond
                        ? 'border-[#FF6B00] bg-orange-100 text-orange-950'
                        : 'border-zinc-200 bg-white text-zinc-900 enabled:hover:border-orange-400 enabled:hover:bg-orange-50'
                "
                @click="emit('selectSecond')"
            >
                <span class="block text-xs leading-tight font-bold sm:text-sm">
                    2.ª opción
                    <span class="sr-only">para {{ candidate.game.name }}</span>
                </span>
                <span
                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                >
                    {{ pointsLabel(2) }}
                </span>
            </button>
            <button
                v-if="needsThirdChoice"
                type="button"
                :disabled="processing"
                :aria-pressed="isThird"
                class="min-h-14 rounded-xl border-2 px-1 py-3 text-center text-xs font-bold transition hover:shadow-sm focus-visible:ring-2 focus-visible:ring-sky-500 focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-75 sm:text-sm"
                :class="
                    isThird
                        ? 'border-sky-500 bg-sky-100 text-sky-950'
                        : 'border-zinc-200 bg-white text-zinc-900 hover:border-sky-400 hover:bg-sky-50'
                "
                @click="emit('selectThird')"
            >
                <span class="block text-xs leading-tight font-bold sm:text-sm">
                    3.ª opción
                    <span class="sr-only">para {{ candidate.game.name }}</span>
                </span>
                <span
                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                >
                    {{ pointsLabel(3) }}
                </span>
            </button>
        </div>

        <div v-if="showConfirmShortcut" class="px-3 pb-3 sm:px-4">
            <button
                type="button"
                aria-controls="vote-confirmation"
                class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                @click="emit('goToConfirmation')"
            >
                Ver resumen y confirmar
                <span aria-hidden="true">↓</span>
            </button>
        </div>

        <!-- La descripción, el historial y los enlaces siguen disponibles. -->
        <details class="group border-t border-zinc-200 bg-zinc-50/70">
            <summary
                class="flex cursor-pointer list-none items-center justify-between px-4 py-3 text-sm font-semibold text-brand-ink [&::-webkit-details-marker]:hidden"
            >
                Ver descripción e historial
                <span class="sr-only">de {{ candidate.game.name }}</span>
                <span
                    aria-hidden="true"
                    class="ml-2 transition-transform group-open:rotate-180"
                    >⌄</span
                >
            </summary>
            <div class="space-y-3 border-t border-zinc-200 px-4 py-4 text-sm">
                <p
                    v-if="candidate.game.short_description"
                    class="leading-relaxed whitespace-pre-line text-zinc-700"
                >
                    {{ candidate.game.short_description }}
                </p>
                <p v-else class="text-zinc-500">
                    Este juego no tiene descripción breve.
                </p>

                <div class="rounded-xl bg-white p-3">
                    <p class="font-bold">
                        <LibraryBig
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                        Historial registrado
                    </p>
                    <p class="mt-1 text-zinc-600">
                        {{ candidate.history.total_plays }}
                        {{
                            candidate.history.total_plays === 1
                                ? 'partida registrada'
                                : 'partidas registradas'
                        }}
                        <template v-if="candidate.history.last_played_at">
                            · Última:
                            {{ formatDate(candidate.history.last_played_at) }}
                        </template>
                    </p>
                    <div class="mt-3 space-y-1.5 border-t border-zinc-100 pt-3">
                        <div
                            v-for="participant in candidate.history
                                .participants"
                            :key="participant.participant_id"
                            class="flex items-start justify-between gap-2"
                        >
                            <span
                                :class="[
                                    'flex min-w-0 items-center gap-1.5',
                                    publicPlayerNameColor(
                                        participant.display_name,
                                        participantColor(
                                            participant.participant_id,
                                        ),
                                    ),
                                ]"
                            >
                                <MeepleIcon
                                    :class="[
                                        'h-3.5 w-3.5 shrink-0',
                                        playerMeepleColor(
                                            participant.display_name,
                                            participantColor(
                                                participant.participant_id,
                                            ),
                                        ),
                                    ]"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 wrap-anywhere">{{
                                    participant.display_name
                                }}</span>
                            </span>
                            <span class="shrink-0 text-zinc-500">
                                {{
                                    !participant.tracked
                                        ? 'Sin historial'
                                        : participant.play_count === 0
                                          ? 'Nunca'
                                          : `${participant.play_count} ${participant.play_count === 1 ? 'partida' : 'partidas'}`
                                }}
                            </span>
                        </div>
                    </div>
                </div>

                <div
                    v-if="
                        externalUrl(candidate.game.bgg_url) ||
                        externalUrl(candidate.game.youtube_url)
                    "
                    class="flex flex-wrap gap-4"
                >
                    <a
                        v-if="externalUrl(candidate.game.bgg_url)"
                        :href="externalUrl(candidate.game.bgg_url)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-bold text-brand-ink underline-offset-2 hover:underline"
                        >BGG
                        <ChainIcon
                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                    /></a>
                    <a
                        v-if="externalUrl(candidate.game.youtube_url)"
                        :href="externalUrl(candidate.game.youtube_url)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center justify-center gap-1.5 font-bold text-brand-ink underline-offset-2 hover:underline"
                        ><YoutubeLogoIcon
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Tutorial</a
                    >
                </div>
            </div>
        </details>
    </article>
</template>
