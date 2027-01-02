<script setup lang="ts">
import { Star } from '@lucide/vue';
import { computed } from 'vue';
import {
    durationLabel,
    heatDescription,
    stripSegments,
    monthGrid,
    monthTitle,
    type AvailabilityWindow,
} from '@/lib/availability';

export interface HeatDay {
    window: number;
    level: number;
    best_yes: number;
    best_maybe: number;
    /** Hay gente, pero nadie coincide el tiempo mínimo. */
    too_short?: boolean;
    segments: Array<{ from: number; to: number; yes: number; maybe: number }>;
}

/*
 * Calendario de coincidencias: cada día propuesto, con la intensidad del
 * mejor momento (5 niveles del color de la paleta) y el número de personas
 * escrito, para no depender solo del color.
 *
 * Con duración mínima, cada día cuenta solo a quien coincide a la vez al
 * menos ese tiempo: un día que no llega sale sin color y con «–», para no
 * invitar a elegirlo.
 */
const props = defineProps<{
    windows: AvailabilityWindow[];
    heat: HeatDay[];
    total: number;
    selected?: number | null;
    recommended?: number | null;
    minDuration?: number | null;
}>();

const emit = defineEmits<{ select: [windowId: number] }>();

const byDate = computed(
    () => new Map(props.windows.map((window) => [window.date, window])),
);
const heatOf = computed(
    () => new Map(props.heat.map((day) => [day.window, day])),
);

const months = computed(() => {
    const keys = [
        ...new Set(props.windows.map((window) => window.date.slice(0, 7))),
    ].sort();

    return keys.map((key) => {
        const [year, month] = key.split('-').map(Number);

        return {
            key,
            title: monthTitle(year, month - 1),
            weeks: monthGrid(year, month - 1),
        };
    });
});

const weekdays = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

function dayNumber(date: string) {
    return Number(date.slice(8));
}

function label(window: AvailabilityWindow) {
    const day = heatOf.value.get(window.id);

    if (day?.too_short && props.minDuration) {
        return `${window.label}: nadie coincide ${durationLabel(props.minDuration)} seguidas`;
    }

    const together = props.minDuration
        ? ` durante ${durationLabel(props.minDuration)} o más`
        : '';

    const recommended =
        props.recommended === window.id ? 'Fecha recomendada. ' : '';

    return `${recommended}${window.label}: ${heatDescription(props.total, day?.best_yes ?? 0, day?.best_maybe ?? 0)}${day?.best_yes || day?.best_maybe ? together : ''}`;
}

/** Cuándo se concentra la gente del día, en una franja mini. */
function strip(window: AvailabilityWindow) {
    const day = heatOf.value.get(window.id);
    if (!day || day.too_short) return [];

    return stripSegments(day.segments, window.slots.length, props.total);
}

function count(windowId: number) {
    const day = heatOf.value.get(windowId);
    if (day?.too_short) return '–';

    return `${day?.best_yes ?? 0}${day?.best_maybe ? `+${day.best_maybe}` : ''}`;
}
</script>

<template>
    <div class="space-y-4" data-heat-calendar>
        <div v-for="month in months" :key="month.key">
            <p class="premium-heading mb-2 text-sm font-black">
                {{ month.title }}
            </p>
            <div
                class="grid grid-cols-7 gap-1.5 text-center"
                role="presentation"
            >
                <span
                    v-for="weekday in weekdays"
                    :key="weekday"
                    class="premium-metadata text-xs font-bold"
                    aria-hidden="true"
                    >{{ weekday }}</span
                >
            </div>
            <div
                v-for="(week, index) in month.weeks"
                :key="index"
                class="mt-1.5 grid grid-cols-7 gap-1.5"
            >
                <template
                    v-for="(date, position) in week"
                    :key="date ?? `empty-${index}-${position}`"
                >
                    <span v-if="date === null" aria-hidden="true" />
                    <button
                        v-else-if="byDate.get(date)"
                        type="button"
                        class="av-cell flex min-h-14 w-full min-w-0 flex-col items-center justify-center overflow-hidden rounded-xl px-0.5 py-1 text-sm font-black"
                        :data-level="
                            heatOf.get(byDate.get(date)!.id)?.level ?? 0
                        "
                        :data-selected="selected === byDate.get(date)!.id"
                        :aria-pressed="selected === byDate.get(date)!.id"
                        :aria-label="label(byDate.get(date)!)"
                        :data-date="date"
                        :data-too-short="
                            heatOf.get(byDate.get(date)!.id)?.too_short ||
                            undefined
                        "
                        @click="emit('select', byDate.get(date)!.id)"
                    >
                        <span
                            class="flex items-center justify-center gap-0.5 leading-none"
                        >
                            {{ dayNumber(date) }}
                            <Star
                                v-if="recommended === byDate.get(date)!.id"
                                class="size-2.5 shrink-0 fill-current"
                                aria-hidden="true"
                                data-recommended
                            />
                        </span>
                        <span
                            class="mt-0.5 max-w-full text-[0.65rem] leading-none font-bold tracking-tighter tabular-nums opacity-90"
                            aria-hidden="true"
                        >
                            {{ count(byDate.get(date)!.id) }}
                        </span>
                        <span
                            v-if="strip(byDate.get(date)!).length"
                            class="av-strip relative mt-1 block h-1.5 w-[84%] overflow-hidden rounded-full"
                            aria-hidden="true"
                            data-strip
                        >
                            <span
                                v-for="(piece, key) in strip(byDate.get(date)!)"
                                :key="key"
                                class="av-strip-fill absolute inset-y-0"
                                :data-peak="piece.peak"
                                :style="{
                                    left: `${piece.left}%`,
                                    width: `${piece.width}%`,
                                    opacity: piece.peak
                                        ? 1
                                        : 0.15 + piece.intensity * 0.45,
                                }"
                            />
                        </span>
                    </button>
                    <span
                        v-else
                        class="premium-metadata flex min-h-12 min-w-0 items-center justify-center text-sm opacity-40"
                        aria-hidden="true"
                    >
                        {{ dayNumber(date) }}
                    </span>
                </template>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-2 text-xs font-semibold"
            aria-hidden="true"
        >
            <span class="premium-metadata">Nadie</span>
            <span
                v-for="level in [0, 1, 2, 3, 4]"
                :key="level"
                class="av-cell inline-block size-5 rounded-md"
                :data-level="level"
            />
            <span class="premium-metadata">Casi todos</span>
            <span class="premium-metadata ml-auto"
                >3+1 = 3 pueden y 1 quizá</span
            >
        </div>
        <p class="premium-metadata text-xs font-semibold">
            La rayita de cada día marca, más intensas, las horas en que coincide
            más gente ese día.
        </p>
        <p
            v-if="minDuration"
            class="premium-metadata text-xs font-semibold"
            data-heat-min-duration
        >
            Cuenta solo a quien coincide a la vez
            {{ durationLabel(minDuration) }} o más. «–»: nadie llega.
        </p>
    </div>
</template>
