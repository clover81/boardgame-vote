<script setup lang="ts">
import { computed } from 'vue';
import {
    heatDescription,
    monthGrid,
    monthTitle,
    type AvailabilityWindow,
} from '@/lib/availability';

export interface HeatDay {
    window: number;
    level: number;
    best_yes: number;
    best_maybe: number;
    segments: Array<{ from: number; to: number; yes: number; maybe: number }>;
}

/*
 * Calendario de coincidencias: cada día propuesto, con la intensidad del
 * mejor momento (5 niveles del color de la paleta) y el número de personas
 * escrito, para no depender solo del color.
 */
const props = defineProps<{
    windows: AvailabilityWindow[];
    heat: HeatDay[];
    total: number;
    selected?: number | null;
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

    return `${window.label}: ${heatDescription(props.total, day?.best_yes ?? 0, day?.best_maybe ?? 0)}`;
}
</script>

<template>
    <div class="space-y-4" data-heat-calendar>
        <div v-for="month in months" :key="month.key">
            <p class="premium-heading mb-2 text-sm font-black">
                {{ month.title }}
            </p>
            <div class="grid grid-cols-7 gap-1 text-center" role="presentation">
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
                class="mt-1 grid grid-cols-7 gap-1"
            >
                <template
                    v-for="(date, position) in week"
                    :key="date ?? `empty-${index}-${position}`"
                >
                    <span v-if="date === null" aria-hidden="true" />
                    <button
                        v-else-if="byDate.get(date)"
                        type="button"
                        class="av-cell flex min-h-12 w-full min-w-0 flex-col items-center justify-center overflow-hidden rounded-xl px-0.5 py-1 text-sm font-black"
                        :data-level="
                            heatOf.get(byDate.get(date)!.id)?.level ?? 0
                        "
                        :data-selected="selected === byDate.get(date)!.id"
                        :aria-pressed="selected === byDate.get(date)!.id"
                        :aria-label="label(byDate.get(date)!)"
                        :data-date="date"
                        @click="emit('select', byDate.get(date)!.id)"
                    >
                        <span class="leading-none">{{ dayNumber(date) }}</span>
                        <span
                            class="mt-0.5 max-w-full text-[0.65rem] leading-none font-bold tracking-tighter tabular-nums opacity-90"
                            aria-hidden="true"
                        >
                            {{ heatOf.get(byDate.get(date)!.id)?.best_yes ?? 0
                            }}{{
                                heatOf.get(byDate.get(date)!.id)?.best_maybe
                                    ? '+' +
                                      heatOf.get(byDate.get(date)!.id)
                                          ?.best_maybe
                                    : ''
                            }}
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
    </div>
</template>
