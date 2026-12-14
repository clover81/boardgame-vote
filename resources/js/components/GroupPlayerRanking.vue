<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { formatWinRate, rankGroupItems, winRatio } from '@/lib/group-ranking';
import { Trophy, UsersRound, Dices } from '@lucide/vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';

import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';

import type {
    GroupRankingPlayer,
    GroupCompanion,
} from '@/types/group-statistics';

const props = defineProps<{
    ranking: GroupRankingPlayer[];
    companions: GroupCompanion[];
    showCompanions?: boolean;
    preview?: boolean;
    previewPlayers?: { id: number; name: string }[];
}>();

type RankingMode = 'total_plays' | 'wins' | 'win_rate';

const mode = ref<RankingMode>('total_plays');
const canPreview = (id: number) =>
    props.previewPlayers?.some((player) => player.id === id) ?? false;

const modes = [
    { id: 'total_plays', label: 'Participación' },
    { id: 'wins', label: 'Victorias' },
    { id: 'win_rate', label: '% victorias' },
] as const;

// El % se ordena con el valor exacto, no con el redondeado que se muestra.
const metric = (player: GroupRankingPlayer): number | null =>
    mode.value === 'win_rate' ? winRatio(player) : player[mode.value];

const positions = computed(() => rankGroupItems(props.ranking, metric));

const maximum = computed(() =>
    mode.value === 'win_rate'
        ? 100
        : Math.max(
              1,
              ...props.ranking.map((player) => player[mode.value] ?? 0),
          ),
);

// Singular o plural según el número de cada jugador ("1 partida", "3 victorias").
const metricLabel = (value: number | null): string => {
    if (mode.value === 'win_rate') return 'de victorias';

    const one = value === 1;

    return mode.value === 'wins'
        ? one
            ? 'victoria'
            : 'victorias'
        : one
          ? 'partida'
          : 'partidas';
};
</script>

<template>
    <div
        class="grid min-w-0 items-start gap-4"
        :class="{ 'lg:grid-cols-2': showCompanions !== false }"
    >
        <section class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6">
            <h2
                class="premium-heading flex items-center gap-2 text-xl font-black"
            >
                <Trophy class="size-5 shrink-0" aria-hidden="true" />
                Nuestros jugadores
            </h2>

            <p class="premium-metadata mt-2 text-sm leading-6">
                Participación y victorias registradas del grupo.
            </p>

            <div
                role="group"
                aria-label="Ordenar jugadores"
                class="mt-3 grid grid-cols-3 gap-1.5 sm:gap-2"
            >
                <button
                    v-for="option in modes"
                    :key="option.id"
                    type="button"
                    :aria-pressed="mode === option.id"
                    class="min-h-11 min-w-0 rounded-xl px-1 text-xs leading-tight font-bold sm:px-2 sm:text-sm"
                    :class="
                        mode === option.id
                            ? 'premium-primary'
                            : 'premium-outline'
                    "
                    @click="mode = option.id"
                >
                    {{ option.label }}
                </button>
            </div>

            <ol v-if="positions.length" class="mt-4 space-y-2">
                <li
                    v-for="player in positions"
                    :key="player.id"
                    class="statistics-premium-row min-w-0 rounded-xl p-2.5 sm:p-3"
                >
                    <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                        <span
                            class="premium-pill flex size-7 shrink-0 items-center justify-center rounded-lg text-xs font-black tabular-nums"
                        >
                            {{ player.position ?? '–' }}
                        </span>

                        <span
                            class="shrink-0"
                            :class="
                                playerMeepleColor(player.name, player.color)
                            "
                        >
                            <MeepleIcon class="size-7" aria-hidden="true" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p
                                class="text-sm font-bold wrap-anywhere"
                                :class="
                                    playerNameColor(player.name, player.color)
                                "
                            >
                                <Link
                                    v-if="
                                        canPreview(player.id) && !player.is_me
                                    "
                                    :href="`/group/statistics?preview_player_id=${player.id}`"
                                    :aria-label="`Consultar estadísticas de ${player.name}`"
                                    class="inline-flex min-h-10 min-w-10 items-center underline decoration-1 underline-offset-4 hover:decoration-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                                >
                                    {{ player.name }}
                                </Link>
                                <template v-else>{{ player.name }}</template>

                                <span
                                    v-if="player.is_me"
                                    class="premium-metadata ml-1 text-xs"
                                >
                                    {{ preview ? '(vista previa)' : '(tú)' }}
                                </span>
                            </p>

                            <div
                                class="statistics-premium-track mt-2 h-1.5 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <div
                                    class="statistics-premium-bar h-full rounded-full"
                                    :style="{
                                        width: `${((player[mode] ?? 0) / maximum) * 100}%`,
                                    }"
                                />
                            </div>
                        </div>

                        <div class="shrink-0 text-right">
                            <p
                                class="premium-heading text-xl font-black tabular-nums"
                            >
                                {{
                                    player[mode] === null
                                        ? '—'
                                        : mode === 'win_rate'
                                          ? `${formatWinRate(player)}%`
                                          : player[mode]
                                }}
                            </p>

                            <p class="premium-metadata text-xs">
                                {{ metricLabel(player[mode]) }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="mode !== 'total_plays'"
                        class="premium-metadata mt-2 pl-1 text-xs leading-5"
                    >
                        <template v-if="player.win_rate !== null">
                            {{
                                mode === 'wins'
                                    ? `${formatWinRate(player)} % · `
                                    : ''
                            }}
                            {{ player.wins }}
                            {{ player.wins === 1 ? 'victoria' : 'victorias' }}
                            en {{ player.known_results }}
                            {{
                                player.known_results === 1
                                    ? 'partida'
                                    : 'partidas'
                            }}
                            con ganador registrado
                        </template>

                        <template v-else>
                            Sin resultados individuales registrados
                        </template>
                    </div>

                    <p
                        v-if="player.known_team_results > 0"
                        class="premium-metadata mt-2 flex items-center gap-1.5 text-xs leading-5"
                    >
                        <UsersRound class="size-3.5 shrink-0" />

                        Cooperativas: {{ player.team_wins }}
                        {{ player.team_wins === 1 ? 'victoria' : 'victorias' }}
                        en {{ player.known_team_results }}
                        {{
                            player.known_team_results === 1
                                ? 'partida'
                                : 'partidas'
                        }}
                    </p>
                </li>
            </ol>

            <p v-else class="premium-metadata mt-4 text-sm">
                Todavía no hay jugadores con partidas registradas.
            </p>

            <p class="premium-metadata mt-4 text-xs leading-5">
                Las partidas sin ganador registrado no se consideran derrotas.
                Los resultados cooperativos se contabilizan por separado. El
                porcentaje utiliza solo partidas individuales con ganador
                registrado; junto a él se muestra el número de partidas de
                referencia.
            </p>
        </section>

        <section
            v-if="showCompanions !== false"
            class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6"
        >
            <h2
                class="premium-heading flex items-center gap-2 text-xl font-black"
            >
                <UsersRound class="size-5 shrink-0" aria-hidden="true" />
                {{
                    preview
                        ? 'Compañeros habituales del jugador'
                        : 'Mis compañeros habituales'
                }}
            </h2>

            <p class="premium-metadata mt-2 text-sm leading-6">
                {{
                    preview
                        ? 'Los jugadores con quienes más partidas ha compartido.'
                        : 'Los amigos con quienes más partidas has compartido.'
                }}
            </p>

            <ul v-if="companions.length" class="mt-4 space-y-2">
                <li
                    v-for="companion in companions"
                    :key="companion.id"
                    class="statistics-premium-row flex min-w-0 items-center gap-3 rounded-xl p-2.5 sm:p-3"
                >
                    <span
                        class="premium-pill flex size-11 shrink-0 items-center justify-center rounded-xl"
                    >
                        <MeepleIcon
                            :class="[
                                'size-7',
                                playerMeepleColor(
                                    companion.name,
                                    companion.color,
                                ),
                            ]"
                            aria-hidden="true"
                        />
                    </span>

                    <p
                        class="min-w-0 flex-1 text-sm font-bold wrap-anywhere"
                        :class="
                            playerNameColor(companion.name, companion.color)
                        "
                    >
                        {{ companion.name }}
                    </p>

                    <div class="shrink-0 text-right">
                        <p
                            class="premium-heading text-lg font-black tabular-nums"
                        >
                            {{ companion.plays_together }}
                        </p>

                        <p class="premium-metadata text-xs">
                            {{
                                companion.plays_together === 1
                                    ? 'Partida juntos'
                                    : 'Partidas juntos'
                            }}
                        </p>
                    </div>
                </li>
            </ul>

            <div
                v-else
                class="premium-metadata mt-5 rounded-xl p-4 text-center text-sm"
            >
                <Dices class="mx-auto mb-2 size-8" />
                Todavía no hay partidas compartidas con otros jugadores del
                grupo.
            </div>
        </section>
    </div>
</template>
