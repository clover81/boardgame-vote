<script setup lang="ts">
import { Clock, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import AvailabilityMeeples, {
    type MeeplePerson,
} from '@/components/availability/AvailabilityMeeples.vue';
import type { AvailabilityOption } from '@/components/availability/AvailabilityOptionCard.vue';
import {
    durationLabel,
    namesList,
    peopleLabel,
    remainingAvailability,
} from '@/lib/availability';

/*
 * La mejor fecha, como una entrada: a la izquierda la casilla del día (como
 * una loseta de tablero) y, tras la línea perforada, horas, duración y
 * quién está. Las acciones van en el hueco por defecto.
 */
const props = defineProps<{
    option: AvailabilityOption;
    total: number;
    responded: number;
    provisional?: boolean;
    /** Con personas (organizador), meeples con nombre; sin ellas, siluetas. */
    people?: Map<number, MeeplePerson>;
}>();

const date = computed(() => {
    const local = new Intl.DateTimeFormat('es-ES', {
        timeZone: 'Europe/Madrid',
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    }).formatToParts(new Date(props.option.start));
    const part = (type: string) =>
        local.find((piece) => piece.type === type)?.value.replace('.', '') ??
        '';

    return {
        weekday: part('weekday'),
        day: part('day'),
        month: part('month'),
    };
});

const remaining = computed(() =>
    remainingAvailability(
        props.total,
        props.responded,
        props.option.yes_count,
        props.option.maybe_count,
    ),
);
const breakdown = computed(() =>
    [
        props.option.maybe_count ? `${props.option.maybe_count} quizá` : '',
        remaining.value.no ? `${remaining.value.no} no pueden` : '',
        remaining.value.pending
            ? `${remaining.value.pending} sin responder`
            : '',
    ]
        .filter(Boolean)
        .join(' · '),
);
const everyone = computed(
    () => props.total > 0 && props.option.yes_count === props.total,
);

const pick = (ids: number[] | undefined) =>
    (ids ?? [])
        .map((id) => props.people?.get(id))
        .filter((person): person is MeeplePerson => person !== undefined);

// Nombres a la vista (organizador): en el móvil no hay «title».
const who = computed(() => ({
    yes: namesList(pick(props.option.yes).map((person) => person.name)),
    maybe: namesList(pick(props.option.maybe).map((person) => person.name)),
    no: namesList(pick(props.option.no).map((person) => person.name)),
    pending: namesList(pick(props.option.pending).map((person) => person.name)),
}));
</script>

<template>
    <article
        class="av-ticket relative overflow-hidden rounded-3xl"
        :aria-label="`La mejor fecha: ${option.day_label}, ${option.time_label}. ${peopleLabel(option.yes_count, option.maybe_count)} de ${total}.`"
        data-best-option
    >
        <div class="flex flex-col sm:flex-row sm:items-stretch">
            <div
                class="av-ticket-stub flex shrink-0 items-center justify-center gap-3 px-4 py-3 text-center sm:w-28 sm:flex-col sm:gap-0 sm:px-2 sm:py-4"
                aria-hidden="true"
            >
                <span class="text-sm font-black tracking-widest uppercase">{{
                    date.weekday
                }}</span>
                <span class="text-5xl leading-none font-black tabular-nums">{{
                    date.day
                }}</span>
                <span class="text-sm font-black tracking-widest uppercase">{{
                    date.month
                }}</span>
            </div>
            <div class="av-ticket-body min-w-0 flex-1 p-4">
                <!-- El título de la sección ya dice «Mejores opciones»: aquí
                     solo se celebra cuando podéis todos. -->
                <p
                    v-if="everyone"
                    class="av-ticket-kicker mb-1.5 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[0.7rem] font-black tracking-wide uppercase"
                >
                    <Sparkles class="size-3.5" aria-hidden="true" />¡Podéis
                    todos!
                </p>
                <p
                    v-else-if="provisional"
                    class="premium-metadata mb-1 text-xs font-bold"
                >
                    Provisional
                </p>
                <h3 class="sr-only">
                    {{ option.day_label }}
                </h3>
                <p
                    class="premium-heading mt-0.5 flex flex-wrap items-center gap-x-2 text-xl font-black tabular-nums"
                >
                    {{ option.time_label }}
                    <span
                        class="premium-metadata inline-flex items-center gap-1 text-sm font-semibold"
                    >
                        <Clock class="size-3.5" aria-hidden="true" />{{
                            durationLabel(option.duration_minutes)
                        }}
                    </span>
                </p>
                <AvailabilityMeeples
                    class="mt-3"
                    size="lg"
                    :total="total"
                    :responded="responded"
                    :yes-count="option.yes_count"
                    :maybe-count="option.maybe_count"
                    :yes="people ? pick(option.yes) : null"
                    :maybe="people ? pick(option.maybe) : null"
                    :no="people ? pick(option.no) : null"
                    :pending="people ? pick(option.pending) : null"
                    :limit="8"
                />
                <p class="premium-heading mt-1 text-lg font-black">
                    {{ option.yes_count }} de {{ total }}
                    {{ option.yes_count === 1 ? 'puede' : 'pueden' }}
                </p>
                <p
                    v-if="breakdown"
                    class="premium-metadata text-xs font-semibold"
                    data-best-breakdown
                >
                    {{ breakdown }}
                </p>
                <p
                    v-if="people && (who.yes || who.maybe)"
                    class="premium-metadata mt-1 text-sm font-semibold wrap-anywhere"
                    data-best-names
                >
                    <template v-if="who.yes">Pueden {{ who.yes }}.</template>
                    <template v-if="who.maybe">
                        Quizá {{ who.maybe }}.</template
                    >
                </p>
                <details
                    v-if="people && (who.no || who.pending)"
                    class="premium-metadata mt-1 text-xs"
                >
                    <summary class="min-h-11 cursor-pointer py-3 font-bold">
                        Ver quién falta
                    </summary>
                    <p v-if="who.no" class="wrap-anywhere">
                        No pueden: {{ who.no }}.
                    </p>
                    <p v-if="who.pending" class="wrap-anywhere">
                        Sin responder: {{ who.pending }}.
                    </p>
                </details>
            </div>
        </div>
        <div
            v-if="$slots.default"
            class="av-ticket-actions flex flex-wrap gap-2 p-3"
        >
            <slot />
        </div>
    </article>
</template>
