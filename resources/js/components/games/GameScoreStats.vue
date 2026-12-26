<script setup lang="ts">
import { Hash } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ScoreTrendChart from '@/components/games/ScoreTrendChart.vue';
import { formatScore } from '@/lib/play-scores';
import {
    defaultScorePlayerId,
    formatScoreDate,
    playedTimes,
    variantLabel,
} from '@/lib/score-stats';
import type { GameScoreStats, ScoreSummary } from '@/lib/score-stats';

// Puntuaciones de un juego sobre todo el historial: por versión (juego
// base o con cada expansión), individuales por jugador y, aparte, las del
// equipo. Máxima y mínima, nunca «mejor»: en algunos juegos gana quien
// menos puntos tiene.
const props = defineProps<{ stats: GameScoreStats }>();

const variantKey = ref(props.stats.variants[0]?.key ?? 'base');
const variant = computed(
    () =>
        props.stats.variants.find((item) => item.key === variantKey.value) ??
        props.stats.variants[0],
);

const players = computed(() => variant.value.individual?.players ?? []);
const playerId = ref<number | null>(
    defaultScorePlayerId(players.value, props.stats.self_player_id),
);
// Al cambiar de versión se mantiene el jugador si tiene puntos en ella.
watch(players, (list) => {
    if (!list.some((player) => player.id === playerId.value)) {
        playerId.value = defaultScorePlayerId(list, props.stats.self_player_id);
    }
});
const player = computed(
    () => players.value.find((item) => item.id === playerId.value) ?? null,
);

const nameOf = (id: number, name: string) =>
    id === props.stats.self_player_id ? `${name} (tú)` : name;

const tiles = (summary: ScoreSummary) => [
    {
        label: 'Máxima',
        value: formatScore(summary.max.value),
        detail: [
            formatScoreDate(summary.max.date),
            playedTimes(summary.max.times),
        ]
            .filter(Boolean)
            .join(' · '),
    },
    {
        label: 'Mínima',
        value: formatScore(summary.min.value),
        detail: [
            formatScoreDate(summary.min.date),
            playedTimes(summary.min.times),
        ]
            .filter(Boolean)
            .join(' · '),
    },
    {
        label: 'Media',
        value: formatScore(summary.average),
        detail:
            summary.scored === 1
                ? 'de 1 partida'
                : `de ${summary.scored} partidas`,
    },
    {
        label: 'Con puntos',
        value: String(summary.scored),
        detail:
            summary.plays === 1
                ? 'de 1 partida'
                : `de ${summary.plays} partidas`,
    },
];

// Con un solo bloque (solo individuales o solo del equipo), en escritorio
// ocupa todo el ancho: cifras en una fila y récords junto al resumen.
const both = computed(() =>
    Boolean(variant.value.individual && variant.value.team),
);

// Cifras largas (millones, decimales): la letra se ajusta al ancho de su
// casilla y solo encoge si no cabe; con más de 9 caracteres, en el móvil
// las casillas van en una columna.
const fitValue = (value: string) => ({
    fontSize: `min(1.25rem, calc(100cqi / ${(value.length * 0.62).toFixed(2)}))`,
});
const longTiles = (summary: ScoreSummary) =>
    tiles(summary).some((tile) => tile.value.length > 9);

const truncatedNote = (summary: ScoreSummary) =>
    summary.series_truncated
        ? `La gráfica muestra las últimas ${props.stats.series_limit}; las cifras, todas.`
        : '';
</script>

<template>
    <section class="mt-6 sm:mt-12" data-game-score-stats>
        <div class="mb-3 sm:mb-6">
            <h2 class="text-xl font-bold sm:text-2xl">
                <Hash
                    class="mr-1 inline-block size-5 shrink-0 align-[-0.12em] text-violet-600 dark:text-violet-300"
                    aria-hidden="true"
                />
                Puntuaciones
            </h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                Solo cuentan las partidas con puntos. Más puntos no siempre es
                mejor: depende del juego.
            </p>
        </div>

        <!-- Versión: juego base o con cada expansión, nunca mezcladas. -->
        <div
            v-if="stats.variants.length > 1"
            class="mb-3 flex flex-wrap gap-2"
            role="radiogroup"
            aria-label="Versión del juego"
        >
            <button
                v-for="item in stats.variants"
                :key="item.key"
                type="button"
                role="radio"
                :aria-checked="item.key === variant.key"
                class="min-h-11 rounded-xl border px-3 py-2 text-sm font-semibold break-words focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                    item.key === variant.key
                        ? 'border-brand bg-violet-50 text-zinc-900 dark:bg-violet-950/30 dark:text-zinc-50'
                        : 'border-zinc-200 bg-white text-zinc-700 hover:border-violet-400 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200'
                "
                @click="variantKey = item.key"
            >
                {{ variantLabel(item) }}
            </button>
        </div>
        <p
            v-else-if="variant.expansion"
            class="mb-3 text-sm font-semibold text-zinc-700 dark:text-zinc-300"
        >
            {{ variantLabel(variant) }}
        </p>

        <div class="grid gap-4" :class="{ 'lg:grid-cols-2': both }">
            <!-- Individuales -->
            <article
                v-if="variant.individual && player"
                class="min-w-0 rounded-2xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-800 dark:bg-zinc-950"
                data-score-individual
            >
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h3
                        class="text-lg font-bold text-zinc-900 dark:text-zinc-100"
                    >
                        Por jugador
                    </h3>
                    <label
                        v-if="players.length > 1"
                        class="flex min-w-0 flex-col text-xs font-semibold text-zinc-600 dark:text-zinc-400"
                    >
                        Ver la evolución de
                        <select
                            v-model="playerId"
                            class="premium-control mt-1 min-h-11 max-w-full rounded-xl px-3 py-2 text-base font-semibold text-zinc-900 dark:text-zinc-100"
                            data-score-player
                        >
                            <option
                                v-for="item in players"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ nameOf(item.id, item.name) }}
                            </option>
                        </select>
                    </label>
                    <p
                        v-else
                        class="text-sm font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        {{ nameOf(player.id, player.name) }}
                    </p>
                </div>

                <dl
                    class="mt-4 grid gap-2 sm:grid-cols-2 sm:gap-3"
                    :class="[
                        longTiles(player) ? 'grid-cols-1' : 'grid-cols-2',
                        { 'lg:grid-cols-4': !both },
                    ]"
                >
                    <div
                        v-for="tile in tiles(player)"
                        :key="tile.label"
                        class="@container min-w-0 rounded-xl bg-zinc-50 px-3 py-2.5 dark:bg-zinc-900"
                    >
                        <dt
                            class="text-xs font-semibold text-zinc-600 dark:text-zinc-400"
                        >
                            {{ tile.label }}
                        </dt>
                        <dd
                            class="mt-0.5 text-xl font-black [overflow-wrap:anywhere] text-zinc-900 tabular-nums dark:text-zinc-50"
                            :style="fitValue(tile.value)"
                        >
                            {{ tile.value }}
                        </dd>
                        <dd
                            v-if="tile.detail"
                            class="text-xs break-words text-zinc-600 dark:text-zinc-400"
                        >
                            {{ tile.detail }}
                        </dd>
                    </div>
                </dl>

                <ScoreTrendChart
                    v-if="player.series.length > 1"
                    :key="`${variant.key}-${player.id}`"
                    :series="player.series"
                    :average="player.average"
                    :truncated="player.series_truncated"
                    :label="`Evolución de ${player.name}`"
                />
                <p
                    v-if="truncatedNote(player)"
                    class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ truncatedNote(player) }}
                </p>

                <div
                    class="lg:gap-x-8"
                    :class="{
                        'lg:grid lg:grid-cols-2':
                            !both && variant.individual.records,
                    }"
                >
                    <!-- Récords del grupo: el valor más alto y el más bajo, con
                     quién y cuándo (en un empate, todos). -->
                    <div
                        v-if="variant.individual.records"
                        class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800"
                        data-score-records
                    >
                        <h4
                            class="text-sm font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            Récords del grupo
                        </h4>
                        <dl class="mt-2 space-y-2 text-sm">
                            <div
                                v-for="[label, record] in [
                                    [
                                        'Más alta',
                                        variant.individual.records.highest,
                                    ],
                                    [
                                        'Más baja',
                                        variant.individual.records.lowest,
                                    ],
                                ] as const"
                                :key="label"
                                class="flex flex-wrap items-baseline gap-x-2"
                            >
                                <dt class="text-zinc-600 dark:text-zinc-400">
                                    {{ label }}
                                </dt>
                                <dd
                                    class="font-bold text-zinc-900 tabular-nums dark:text-zinc-50"
                                >
                                    {{ formatScore(record.value) }}
                                </dd>
                                <dd
                                    class="min-w-0 text-zinc-700 dark:text-zinc-300"
                                >
                                    <template
                                        v-for="(
                                            holder, index
                                        ) in record.holders"
                                        :key="holder.id"
                                        >{{ index ? ', ' : '— '
                                        }}{{ holder.name }}
                                        <span
                                            class="text-zinc-500 dark:text-zinc-400"
                                            >({{
                                                formatScoreDate(holder.date)
                                            }})</span
                                        ></template
                                    >
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Resumen de cada jugador, por nombre (no es una
                     clasificación). Tocar uno muestra su evolución. -->
                    <div
                        v-if="players.length > 1"
                        class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800"
                    >
                        <h4
                            class="text-sm font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            Cada jugador
                        </h4>
                        <ul
                            class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800"
                        >
                            <li v-for="item in players" :key="item.id">
                                <button
                                    type="button"
                                    class="flex min-h-11 w-full flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 rounded-lg px-1 py-2 text-left text-sm focus-visible:outline-2 focus-visible:outline-brand"
                                    :aria-pressed="item.id === playerId"
                                    :class="
                                        item.id === playerId
                                            ? 'bg-violet-50 dark:bg-violet-950/30'
                                            : 'hover:bg-zinc-50 dark:hover:bg-zinc-900'
                                    "
                                    data-score-player-row
                                    @click="playerId = item.id"
                                >
                                    <span
                                        class="font-semibold break-words text-zinc-900 dark:text-zinc-100"
                                        >{{ nameOf(item.id, item.name) }}</span
                                    >
                                    <span
                                        class="text-zinc-600 tabular-nums dark:text-zinc-400"
                                        >máx.
                                        <strong
                                            class="text-zinc-900 dark:text-zinc-100"
                                            >{{
                                                formatScore(item.max.value)
                                            }}</strong
                                        >
                                        · media
                                        {{ formatScore(item.average) }} ·
                                        {{ item.scored }} de
                                        {{ item.plays }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
            </article>

            <!-- Del equipo, aparte -->
            <article
                v-if="variant.team"
                class="min-w-0 rounded-2xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-800 dark:bg-zinc-950"
                data-score-team
            >
                <h3 class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    Del equipo
                </h3>
                <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">
                    Partidas cooperativas, ganadas o perdidas.
                </p>

                <dl
                    class="mt-4 grid gap-2 sm:grid-cols-2 sm:gap-3"
                    :class="[
                        longTiles(variant.team) ? 'grid-cols-1' : 'grid-cols-2',
                        { 'lg:grid-cols-4': !both },
                    ]"
                >
                    <div
                        v-for="tile in tiles(variant.team)"
                        :key="tile.label"
                        class="@container min-w-0 rounded-xl bg-zinc-50 px-3 py-2.5 dark:bg-zinc-900"
                    >
                        <dt
                            class="text-xs font-semibold text-zinc-600 dark:text-zinc-400"
                        >
                            {{ tile.label }}
                        </dt>
                        <dd
                            class="mt-0.5 text-xl font-black [overflow-wrap:anywhere] text-zinc-900 tabular-nums dark:text-zinc-50"
                            :style="fitValue(tile.value)"
                        >
                            {{ tile.value }}
                        </dd>
                        <dd
                            v-if="tile.detail"
                            class="text-xs break-words text-zinc-600 dark:text-zinc-400"
                        >
                            {{ tile.detail }}
                        </dd>
                    </div>
                </dl>

                <ScoreTrendChart
                    v-if="variant.team.series.length > 1"
                    :key="`${variant.key}-team`"
                    :series="variant.team.series"
                    :average="variant.team.average"
                    :truncated="variant.team.series_truncated"
                    label="Evolución de los puntos del equipo"
                />
                <p
                    v-if="truncatedNote(variant.team)"
                    class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ truncatedNote(variant.team) }}
                </p>
            </article>
        </div>
    </section>
</template>
