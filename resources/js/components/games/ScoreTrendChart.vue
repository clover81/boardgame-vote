<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useId,
    watch,
} from 'vue';
import { formatScore } from '@/lib/play-scores';
import {
    averageMark,
    chartGeometry,
    formatScoreDate,
    nearestIndex,
} from '@/lib/score-stats';
import type { ScoreSeriesPoint } from '@/lib/score-stats';

// Evolución cronológica de unas puntuaciones: una sola serie (sin
// leyenda), línea fina, la media como referencia discontinua y el cero si
// hay negativos y positivos. Al pasar el dedo o el ratón (o con las
// flechas) se ve cada partida; «Ver los valores» lo da en lista.
const props = defineProps<{
    series: ScoreSeriesPoint[];
    average: number;
    label: string;
    // La serie muestra solo las últimas partidas; la media es de todas.
    truncated?: boolean;
}>();

const id = useId();
const HEIGHT = 168;
const PAD_X = 14;
const PAD_Y = 18;

const frame = ref<HTMLElement | null>(null);
const width = ref(320);
let observer: ResizeObserver | null = null;

onMounted(() => {
    if (!frame.value) return;
    width.value = frame.value.clientWidth || width.value;
    observer = new ResizeObserver(([entry]) => {
        width.value = Math.max(200, Math.round(entry.contentRect.width));
    });
    observer.observe(frame.value);
});
onBeforeUnmount(() => observer?.disconnect());

const geometry = computed(() =>
    chartGeometry(
        props.series.map((point) => point.value),
        { width: width.value, height: HEIGHT, padX: PAD_X, padY: PAD_Y },
    ),
);

// La media es de todo el historial; si la serie es solo la parte reciente
// puede quedar fuera de su escala: entonces no se dibuja y la leyenda dice
// su valor y hacia dónde queda.
const mean = computed(() => averageMark(props.average, geometry.value));
const showMeanLine = computed(
    () => mean.value?.side === 'inside' && props.series.length > 2,
);
const showMeanLegend = computed(
    () =>
        mean.value !== null &&
        (props.series.length > 2 ||
            props.truncated ||
            mean.value.side !== 'inside'),
);
const meanLabel = computed(() => {
    const name = props.truncated ? 'Media histórica' : 'Media';
    const where = {
        inside: '',
        above: ', por encima de la gráfica',
        below: ', por debajo de la gráfica',
    }[mean.value?.side ?? 'inside'];
    return `${name} ${formatScore(props.average)}${where}`;
});

const values = computed(() => props.series.map((point) => point.value));
const high = computed(() => Math.max(...values.value));
const low = computed(() => Math.min(...values.value));
const crossesZero = computed(() => low.value < 0 && high.value > 0);
const showMarkers = computed(() => props.series.length <= 24);

const active = ref<number | null>(null);
const activePoint = computed(() =>
    active.value === null ? null : props.series[active.value],
);
const activeXY = computed(() =>
    active.value === null ? null : geometry.value.points[active.value],
);

const pick = (event: PointerEvent) => {
    const rect = (event.currentTarget as SVGElement).getBoundingClientRect();
    active.value = nearestIndex(
        geometry.value.points,
        event.clientX - rect.left,
    );
};

const onKey = (event: KeyboardEvent) => {
    const last = props.series.length - 1;
    const current = active.value ?? last;
    const next =
        {
            ArrowLeft: Math.max(0, current - 1),
            ArrowRight: Math.min(last, current + 1),
            Home: 0,
            End: last,
        }[event.key] ?? null;
    if (next === null) return;
    event.preventDefault();
    active.value = next;
};

// La lectura se mide para que no se salga por los lados, aunque el número
// sea largo y la letra grande.
const tooltip = ref<HTMLElement | null>(null);
const tooltipWidth = ref(128);
watch(
    () => active.value,
    async () => {
        await nextTick();
        if (tooltip.value) tooltipWidth.value = tooltip.value.offsetWidth;
    },
);
const tooltipLeft = computed(() => {
    if (!activeXY.value) return 0;
    const half = Math.min(tooltipWidth.value, width.value) / 2;
    return Math.min(Math.max(activeXY.value.x, half), width.value - half);
});

// Dentro de la gráfica, al otro lado del punto: no tapa lo de alrededor.
const tooltipBelow = computed(() => (activeXY.value?.y ?? HEIGHT) < HEIGHT / 2);
const tooltipTop = computed(() =>
    activeXY.value ? activeXY.value.y + (tooltipBelow.value ? 12 : -12) : 0,
);

const points = (value: number) => (value === 1 ? 'punto' : 'puntos');
</script>

<template>
    <figure class="mt-4">
        <div ref="frame" class="relative">
            <svg
                :width="width"
                :height="HEIGHT"
                :viewBox="`0 0 ${width} ${HEIGHT}`"
                class="block touch-pan-y overflow-visible rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                role="img"
                tabindex="0"
                :aria-label="`${label}: ${series.length} partidas, de ${formatScore(low)} a ${formatScore(high)} puntos. Usa las flechas para recorrerlas.`"
                :aria-describedby="`${id}-readout`"
                @pointermove="pick"
                @pointerdown="pick"
                @pointerleave="
                    (event: PointerEvent) => {
                        if (event.pointerType === 'mouse') active = null;
                    }
                "
                @focus="active = active ?? series.length - 1"
                @blur="active = null"
                @keydown="onKey"
            >
                <!-- Rejilla: máxima y mínima, finas y discretas. -->
                <g
                    class="text-zinc-200 dark:text-zinc-800"
                    stroke="currentColor"
                    stroke-width="1"
                >
                    <line
                        :x1="0"
                        :x2="width"
                        :y1="geometry.yFor(high)"
                        :y2="geometry.yFor(high)"
                    />
                    <line
                        v-if="low !== high"
                        :x1="0"
                        :x2="width"
                        :y1="geometry.yFor(low)"
                        :y2="geometry.yFor(low)"
                    />
                </g>
                <line
                    v-if="crossesZero"
                    class="text-zinc-300 dark:text-zinc-600"
                    stroke="currentColor"
                    stroke-width="1"
                    :x1="0"
                    :x2="width"
                    :y1="geometry.yFor(0)"
                    :y2="geometry.yFor(0)"
                />

                <!-- Media: referencia discontinua, con su nombre y valor. -->
                <line
                    v-if="showMeanLine && mean?.side === 'inside'"
                    class="text-zinc-500 dark:text-zinc-400"
                    stroke="currentColor"
                    stroke-width="1.5"
                    stroke-dasharray="6 4"
                    :x1="0"
                    :x2="width"
                    :y1="mean.y"
                    :y2="mean.y"
                />

                <path
                    :d="geometry.path"
                    fill="none"
                    class="text-brand dark:text-highlight-ink"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

                <g
                    v-if="showMarkers"
                    class="text-brand dark:text-highlight-ink"
                >
                    <circle
                        v-for="(point, index) in geometry.points"
                        :key="series[index].play_id"
                        :cx="point.x"
                        :cy="point.y"
                        r="4"
                        fill="currentColor"
                        class="stroke-white dark:stroke-zinc-950"
                        stroke-width="2"
                    />
                </g>

                <!-- Cursor: línea vertical y punto activo. -->
                <g v-if="activeXY">
                    <line
                        class="text-zinc-400 dark:text-zinc-500"
                        stroke="currentColor"
                        stroke-width="1"
                        :x1="activeXY.x"
                        :x2="activeXY.x"
                        :y1="0"
                        :y2="HEIGHT"
                    />
                    <circle
                        :cx="activeXY.x"
                        :cy="activeXY.y"
                        r="6"
                        fill="currentColor"
                        class="stroke-white text-brand dark:stroke-zinc-950 dark:text-highlight-ink"
                        stroke-width="2"
                    />
                </g>
            </svg>

            <!-- Valores de referencia, fuera del trazo y en tinta de texto. -->
            <span
                class="pointer-events-none absolute left-0 rounded bg-white/85 px-1 text-xs font-semibold text-zinc-600 tabular-nums dark:bg-zinc-950/85 dark:text-zinc-300"
                :style="{ top: `${geometry.yFor(high) - 20}px` }"
                >{{ formatScore(high) }}</span
            >
            <span
                v-if="low !== high"
                class="pointer-events-none absolute left-0 rounded bg-white/85 px-1 text-xs font-semibold text-zinc-600 tabular-nums dark:bg-zinc-950/85 dark:text-zinc-300"
                :style="{ top: `${geometry.yFor(low) + 3}px` }"
                >{{ formatScore(low) }}</span
            >

            <!-- Lectura del punto activo: el valor manda, la fecha después. -->
            <div
                v-if="activePoint"
                :id="`${id}-readout`"
                ref="tooltip"
                class="pointer-events-none absolute z-10 w-max max-w-full -translate-x-1/2 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-center [overflow-wrap:anywhere] shadow-md dark:border-zinc-700 dark:bg-zinc-900"
                :class="{ '-translate-y-full': !tooltipBelow }"
                :style="{ left: `${tooltipLeft}px`, top: `${tooltipTop}px` }"
                aria-live="polite"
            >
                <span
                    class="block text-sm font-bold text-zinc-900 tabular-nums dark:text-zinc-50"
                    >{{ formatScore(activePoint.value) }}
                    {{ points(activePoint.value) }}</span
                >
                <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{
                    formatScoreDate(activePoint.date)
                }}</span>
            </div>
            <span v-else :id="`${id}-readout`" class="sr-only"></span>
        </div>

        <figcaption class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
            <span class="flex flex-wrap justify-between gap-x-3">
                <span>{{ formatScoreDate(series[0].date) }}</span>
                <span class="text-right">{{
                    formatScoreDate(series[series.length - 1].date)
                }}</span>
            </span>
            <span
                v-if="showMeanLegend"
                class="mt-1 flex items-center gap-1.5 text-zinc-600 tabular-nums dark:text-zinc-300"
                data-score-mean
            >
                <svg
                    v-if="showMeanLine"
                    width="18"
                    height="2"
                    aria-hidden="true"
                >
                    <line
                        x1="0"
                        x2="18"
                        y1="1"
                        y2="1"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-dasharray="4 3"
                    />
                </svg>
                <span v-else-if="mean?.side !== 'inside'" aria-hidden="true">{{
                    mean?.side === 'above' ? '↑' : '↓'
                }}</span>
                {{ meanLabel }}
            </span>
        </figcaption>

        <details class="mt-2 text-sm">
            <summary
                class="-mx-1 inline-flex min-h-11 cursor-pointer items-center rounded-lg px-1 font-semibold text-brand-ink focus-visible:outline-2 focus-visible:outline-brand dark:text-highlight-ink"
            >
                Ver los valores
            </summary>
            <ol
                class="mt-1 divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800"
            >
                <li
                    v-for="point in [...series].reverse()"
                    :key="point.play_id"
                    class="flex justify-between gap-3 px-3 py-1.5"
                >
                    <span class="text-zinc-600 dark:text-zinc-400">{{
                        formatScoreDate(point.date)
                    }}</span>
                    <span
                        class="font-semibold text-zinc-900 tabular-nums dark:text-zinc-100"
                        >{{ formatScore(point.value) }}</span
                    >
                </li>
            </ol>
        </details>
    </figure>
</template>
