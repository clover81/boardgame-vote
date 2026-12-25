<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import type { PollCreateGame } from '@/types/poll-create';

defineProps<{
    processing: boolean;
    isSecondGame: boolean;
    createSecondGame: boolean;
    rankingDescription: string;
    automaticRanking: boolean;
    collections: Array<{ id: number; name: string }>;
    players: Array<{ id: number; name: string }>;
    candidateCount: number;
    games: PollCreateGame[];
    brokenCoverIds: number[];
    expansionName: (game: PollCreateGame) => string | null;
    canCreate: boolean;
    issues: Array<{ key: string; href: string; message: string }>;
}>();

const emit = defineEmits<{
    coverError: [gameId: number];
}>();
</script>

<template>
    <section
        :inert="processing"
        id="poll-review"
        class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
    >
        <div class="flex items-center gap-3">
            <div
                class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
            >
                4
            </div>

            <div>
                <p class="font-bold text-zinc-900 dark:text-zinc-100">
                    Revisar y crear
                </p>

                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    Comprueba rápidamente la sesión antes de crearla.
                </p>
            </div>
        </div>

        <!-- RESUMEN: una fila por dato; lo que falta, en rojo. -->

        <p
            class="mt-4 text-sm font-semibold text-brand-ink dark:text-highlight-ink"
        >
            {{
                isSecondGame
                    ? 'Segunda partida · Votación independiente'
                    : createSecondGame
                      ? 'Primera partida · Después configurarás la segunda'
                      : 'Sesión de un juego'
            }}
        </p>

        <dl class="premium-divider mt-3 divide-y text-sm">
            <div class="flex gap-3 py-2">
                <dt class="premium-metadata w-24 shrink-0 font-semibold">
                    Puntuación
                </dt>
                <dd class="min-w-0 font-semibold">
                    {{ rankingDescription }}
                    <span v-if="automaticRanking"> (automática)</span>
                </dd>
            </div>
            <div class="flex gap-3 py-2">
                <dt class="premium-metadata w-24 shrink-0 font-semibold">
                    Colecciones
                </dt>
                <dd class="min-w-0 font-bold wrap-anywhere">
                    <template v-if="collections.length">
                        {{ collections.map((c) => c.name).join(', ') }}
                    </template>
                    <span v-else class="text-red-700 dark:text-red-400">
                        Falta seleccionar
                    </span>
                </dd>
            </div>
            <div class="flex gap-3 py-2">
                <dt class="premium-metadata w-24 shrink-0 font-semibold">
                    Jugadores
                </dt>
                <dd class="min-w-0">
                    <ul
                        v-if="players.length"
                        class="flex flex-wrap gap-x-3 gap-y-1"
                    >
                        <li
                            v-for="player in players"
                            :key="player.id"
                            :class="[
                                'inline-flex items-center gap-1 font-bold',
                                playerNameColor(player.name),
                            ]"
                        >
                            <MeepleIcon
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />{{ player.name }}
                        </li>
                    </ul>
                    <span
                        v-if="players.length < 2"
                        class="block text-red-700 dark:text-red-400"
                    >
                        Mínimo 2
                    </span>
                </dd>
            </div>
            <div class="flex gap-3 py-2">
                <dt class="premium-metadata w-24 shrink-0 font-semibold">
                    Candidatos
                </dt>
                <dd
                    class="min-w-0 font-bold"
                    :class="
                        candidateCount >= 1
                            ? ''
                            : 'text-red-700 dark:text-red-400'
                    "
                >
                    {{
                        candidateCount === 1
                            ? '1 juego'
                            : `${candidateCount} juegos`
                    }}
                    <span v-if="candidateCount < 1" class="font-normal">
                        · mínimo 1</span
                    >
                </dd>
            </div>
        </dl>

        <!-- JUEGOS -->

        <div v-if="games.length" class="premium-divider mt-2 border-t pt-3">
            <p
                class="premium-metadata text-xs font-bold tracking-wide uppercase"
            >
                Se votará entre
            </p>

            <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
                <div
                    v-for="game in games"
                    :key="game.id"
                    class="flex items-center gap-3 rounded-xl bg-zinc-50 p-2 dark:bg-zinc-900"
                >
                    <div
                        class="flex h-10 w-8 shrink-0 items-center justify-center overflow-hidden rounded-md bg-zinc-200 dark:bg-zinc-800"
                    >
                        <img
                            v-if="
                                game.image_url &&
                                !brokenCoverIds.includes(game.id)
                            "
                            :src="game.image_url"
                            :alt="game.name"
                            loading="lazy"
                            class="h-full w-full object-contain p-0.5"
                            @error="emit('coverError', game.id)"
                        />
                        <span v-else aria-hidden="true"
                            ><PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                        /></span>
                    </div>

                    <div class="min-w-0">
                        <p
                            class="truncate font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            {{ game.name }}
                        </p>

                        <p
                            v-if="expansionName(game)"
                            class="truncate text-xs font-semibold text-brand-ink dark:text-violet-300"
                        >
                            <BuildingComplexPlus
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            {{ expansionName(game) }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- MENSAJE -->

        <div
            class="mt-4 rounded-xl p-3"
            :class="
                canCreate
                    ? 'bg-green-50 text-green-700 dark:bg-green-950/20 dark:text-green-300'
                    : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300'
            "
        >
            <p class="font-semibold">
                <template v-if="canCreate">
                    ✓ Todo preparado para crear la votación.
                </template>

                <template v-else>
                    Revisa estos puntos para continuar:
                </template>
            </p>

            <ul v-if="!canCreate" class="mt-2 space-y-1 text-sm">
                <li v-for="issue in issues" :key="issue.key">
                    <a
                        :href="issue.href"
                        class="font-medium underline underline-offset-4 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:text-highlight-ink"
                    >
                        {{ issue.message }}
                    </a>
                </li>
            </ul>
        </div>
    </section>
</template>
