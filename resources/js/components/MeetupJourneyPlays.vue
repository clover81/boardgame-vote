<script setup lang="ts">
import { shortExpansionName } from '@/lib/expansion-name';
import { Crown, Dices } from '@lucide/vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import { playerNameColor } from '@/lib/player-colors';
import type { JourneyPlay } from '@/types/meetup-journey';

defineProps<{ plays: JourneyPlay[] }>();

// La página pública usa siempre fondo claro: evitamos los tonos de modo oscuro.
const nameColor = (name: string, color: string | null) =>
    playerNameColor(name, color)
        .split(' ')
        .filter((token) => !token.startsWith('dark:'))
        .join(' ');
</script>

<template>
    <section
        aria-labelledby="journey-plays-heading"
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
    >
        <h2
            id="journey-plays-heading"
            class="flex items-center gap-2 text-lg font-black"
        >
            <Dices class="size-5 text-brand-ink" aria-hidden="true" />
            Así fue la partida
        </h2>

        <p v-if="!plays.length" class="mt-2 text-sm text-zinc-600">
            Esta partida aún no se ha registrado.
        </p>

        <ul class="mt-3 space-y-3">
            <li
                v-for="play in plays"
                :key="play.id"
                class="overflow-hidden rounded-2xl border border-violet-100 bg-[#faf8fc]"
            >
                <div class="flex items-center gap-3 p-3">
                    <img
                        v-if="play.game.image_url"
                        :src="play.game.image_url"
                        :alt="`Portada de ${play.game.name}`"
                        class="size-16 shrink-0 rounded-xl bg-white object-cover"
                        loading="lazy"
                    />
                    <div
                        v-else
                        class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-white text-brand-ink"
                        aria-hidden="true"
                    >
                        <Dices class="size-7" />
                    </div>

                    <div class="min-w-0">
                        <p class="text-base font-black wrap-anywhere">
                            {{ play.game.name }}
                        </p>
                        <p
                            v-if="play.expansion_name"
                            class="text-xs font-semibold text-zinc-600"
                        >
                            +
                            {{
                                shortExpansionName(
                                    play.game.name,
                                    play.expansion_name,
                                )
                            }}
                        </p>
                        <PlayTeamResultBadge
                            v-if="play.team_result"
                            :result="play.team_result"
                            class="mt-1"
                        />
                    </div>
                </div>

                <ul
                    v-if="play.players.length"
                    class="flex flex-wrap gap-1.5 border-t border-violet-100 bg-white p-3"
                    aria-label="Jugadores"
                >
                    <li
                        v-for="player in play.players"
                        :key="player.name"
                        class="inline-flex min-h-8 items-center gap-1 rounded-full border px-2.5 text-sm font-bold"
                        :class="
                            player.is_winner
                                ? 'border-highlight bg-[#f4ffcc]'
                                : 'border-zinc-200 bg-white'
                        "
                    >
                        <Crown
                            v-if="player.is_winner"
                            class="size-4 text-brand-ink"
                            aria-label="Ganador"
                        />
                        <span :class="nameColor(player.name, player.color)">
                            {{ player.name }}
                        </span>
                        <span
                            v-if="player.is_you"
                            class="text-xs font-semibold text-zinc-500"
                        >
                            (tú)
                        </span>
                    </li>
                </ul>
            </li>
        </ul>
    </section>
</template>
