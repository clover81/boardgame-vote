<script setup lang="ts">
import { computed } from 'vue';
import type { HeatDay } from '@/components/availability/AvailabilityHeatCalendar.vue';
import {
    daySummary,
    draftFromRanges,
    peopleLabel,
    type AvailabilityRange,
    type AvailabilityWindow,
} from '@/lib/availability';

export interface TimelinePerson {
    id: number;
    name: string;
    responded: boolean;
    unavailable: boolean;
    ranges: AvailabilityRange[];
}

/*
 * Un día en detalle: una fila por persona con sus franjas y, abajo, cuántos
 * coinciden a cada hora. Cada fila tiene también su texto («18:00–22:00»).
 */
const props = defineProps<{
    window: AvailabilityWindow;
    day: HeatDay | undefined;
    people: TimelinePerson[];
    total: number;
}>();

const slots = computed(() => props.window.slots.length);
const ticks = computed(() =>
    props.window.slots.filter(
        (slot) => slot.minute === 0 && slot.hour % 2 === 0,
    ),
);

function bars(person: TimelinePerson) {
    return person.ranges
        .filter((range) => range.window === props.window.id)
        .map((range) => ({
            left: `${(range.from / slots.value) * 100}%`,
            width: `${((range.to - range.from) / slots.value) * 100}%`,
            state: range.state,
        }));
}

function status(person: TimelinePerson) {
    if (!person.responded) return 'Sin responder';
    if (person.unavailable) return 'No puede ningún día';
    const summary = daySummary(props.window, draftFromRanges(person.ranges));

    return summary === 'Sin marcar' ? 'No puede este día' : summary;
}

function bandStyle(segment: { yes: number; maybe: number }) {
    const score = (segment.yes + segment.maybe / 2) / Math.max(props.total, 1);
    const level =
        score <= 0 ? 0 : Math.max(1, Math.min(4, Math.ceil(score * 4)));

    return level;
}
</script>

<template>
    <div class="space-y-2" data-day-timeline>
        <div class="relative h-4" aria-hidden="true">
            <span
                v-for="tick in ticks"
                :key="tick.index"
                class="premium-metadata absolute -translate-x-1/2 text-[0.7rem] font-bold tabular-nums"
                :style="{ left: `${(tick.index / slots) * 100}%` }"
                >{{ String(tick.hour).padStart(2, '0') }}</span
            >
        </div>

        <ul v-if="people.length" class="space-y-2">
            <li v-for="person in people" :key="person.id" class="space-y-1">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-x-2"
                >
                    <span
                        class="premium-heading text-sm font-black wrap-anywhere"
                        >{{ person.name }}</span
                    >
                    <span class="premium-metadata text-xs font-semibold">{{
                        status(person)
                    }}</span>
                </div>
                <div
                    class="av-track relative h-3 overflow-hidden rounded-full"
                    aria-hidden="true"
                >
                    <span
                        v-for="(bar, index) in bars(person)"
                        :key="index"
                        class="absolute inset-y-0 rounded-full"
                        :class="bar.state === 'yes' ? 'av-yes' : 'av-maybe'"
                        :style="{ left: bar.left, width: bar.width }"
                    />
                </div>
            </li>
        </ul>

        <div v-if="day" class="pt-1">
            <p class="premium-heading text-sm font-black">Juntos</p>
            <div
                class="mt-1 flex h-7 gap-px overflow-hidden rounded-lg"
                aria-hidden="true"
            >
                <span
                    v-for="(segment, index) in day.segments"
                    :key="index"
                    class="av-cell flex h-full items-center justify-center border-0 text-[0.7rem] font-black tabular-nums"
                    :data-level="bandStyle(segment)"
                    :style="{
                        flexGrow: segment.to - segment.from,
                        flexBasis: 0,
                    }"
                >
                    <template
                        v-if="
                            segment.to - segment.from >= 2 &&
                            segment.yes + segment.maybe > 0
                        "
                        >{{ segment.yes
                        }}{{
                            segment.maybe ? '+' + segment.maybe : ''
                        }}</template
                    >
                </span>
            </div>
            <p v-if="people.length" class="sr-only">
                <template v-for="(segment, index) in day.segments" :key="index">
                    De {{ window.slots[segment.from]?.label }} a
                    {{ window.slots[segment.to]?.label ?? window.end_label }}:
                    {{ peopleLabel(segment.yes, segment.maybe) }}.
                </template>
            </p>
            <ul v-else class="mt-2 space-y-1 text-xs" data-aggregate-hours>
                <li
                    v-for="segment in day.segments"
                    :key="segment.from"
                    class="flex flex-wrap justify-between gap-x-2"
                >
                    <span class="premium-metadata tabular-nums"
                        >{{ window.slots[segment.from]?.label }}–{{
                            window.slots[segment.to]?.label ?? window.end_label
                        }}</span
                    >
                    <span class="premium-heading font-semibold">{{
                        peopleLabel(segment.yes, segment.maybe)
                    }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
