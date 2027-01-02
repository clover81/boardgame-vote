<script setup lang="ts">
import { computed } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import {
    meepleInitials,
    meepleRow,
    peopleLabel,
    remainingAvailability,
} from '@/lib/availability';
import { playerMeepleColorIfAny } from '@/lib/player-colors';

export interface MeeplePerson {
    id: number;
    name: string;
    color: string | null;
}

/*
 * Quién está en una opción, como fichas sobre el tablero: de color los que
 * pueden, a medio tono con «?» los de quizá, «×» los que no y «…» los pendientes.
 *
 * Con nombres (organizador) cada meeple lleva el color de su jugador (o el
 * de la paleta si no tiene) y su inicial, para distinguirlos en el móvil,
 * donde no hay «title» al pasar el ratón. Sin nombres (invitado) son
 * siluetas del color de la paleta: solo números, la misma privacidad. El texto para lectores de pantalla va aparte.
 */
const props = withDefaults(
    defineProps<{
        total: number;
        responded: number;
        yesCount: number;
        maybeCount: number;
        yes?: MeeplePerson[] | null;
        maybe?: MeeplePerson[] | null;
        no?: MeeplePerson[] | null;
        pending?: MeeplePerson[] | null;
        limit?: number;
        size?: 'sm' | 'lg';
    }>(),
    { yes: null, maybe: null, no: null, pending: null, limit: 8, size: 'sm' },
);

const named = computed(() => props.yes !== null);

const row = computed(() => {
    if (named.value) {
        return meepleRow<MeeplePerson | null>(
            props.yes ?? [],
            props.maybe ?? [],
            props.no ?? [],
            props.pending ?? [],
            props.limit,
        );
    }
    const blank = (count: number) =>
        Array.from({ length: Math.max(0, count) }, () => null);

    const remaining = remainingAvailability(
        props.total,
        props.responded,
        props.yesCount,
        props.maybeCount,
    );

    return meepleRow<MeeplePerson | null>(
        blank(props.yesCount),
        blank(props.maybeCount),
        blank(remaining.no),
        blank(remaining.pending),
        props.limit,
    );
});

// Iniciales calculadas sobre todos (pueden, quizá, no y pendientes son el grupo
// entero), así que cada persona lleva la misma en todas las opciones.
const initials = computed(() =>
    named.value
        ? meepleInitials([
              ...(props.yes ?? []),
              ...(props.maybe ?? []),
              ...(props.no ?? []),
              ...(props.pending ?? []),
          ])
        : new Map<number, string>(),
);

const spoken = computed(() => {
    const base = `${peopleLabel(props.yesCount, props.maybeCount)} de ${props.total}`;
    const remaining = remainingAvailability(
        props.total,
        props.responded,
        props.yesCount,
        props.maybeCount,
    );
    const summary = `${base}. ${remaining.no} no pueden, ${remaining.pending} sin responder`;
    if (!named.value) return summary;
    const names = (people: MeeplePerson[] | null) =>
        (people ?? []).map((person) => person.name).join(', ');

    return [
        summary,
        props.yes?.length ? `Pueden: ${names(props.yes)}` : '',
        props.maybe?.length ? `Quizá: ${names(props.maybe)}` : '',
        props.no?.length ? `No pueden: ${names(props.no)}` : '',
        props.pending?.length ? `Sin responder: ${names(props.pending)}` : '',
    ]
        .filter(Boolean)
        .join('. ');
});
</script>

<template>
    <span class="flex flex-wrap items-end gap-x-0.5 gap-y-1" data-meeples>
        <span class="sr-only">{{ spoken }}</span>
        <span
            v-for="(meeple, index) in row.shown"
            :key="index"
            class="av-meeple relative inline-flex"
            :class="size === 'lg' ? 'size-8' : 'size-6'"
            :data-state="meeple.state"
            :title="meeple.item?.name"
            aria-hidden="true"
        >
            <MeepleIcon
                class="size-full"
                :class="
                    (meeple.state === 'yes' || meeple.state === 'maybe') &&
                    meeple.item
                        ? playerMeepleColorIfAny(
                              meeple.item.name,
                              meeple.item.color,
                          )
                        : null
                "
            />
            <span
                v-if="meeple.item"
                class="av-meeple-initial absolute inset-x-0 bottom-[14%] text-center leading-none font-black"
                :class="size === 'lg' ? 'text-[0.7rem]' : 'text-[0.55rem]'"
                data-initial
                >{{ initials.get(meeple.item.id) }}</span
            >
            <span
                v-if="meeple.state !== 'yes'"
                class="av-meeple-mark absolute -top-1 -right-1 flex size-3.5 items-center justify-center rounded-full text-[0.55rem] leading-none font-black"
                >{{
                    meeple.state === 'maybe'
                        ? '?'
                        : meeple.state === 'no'
                          ? '×'
                          : '…'
                }}</span
            >
        </span>
        <span
            v-if="row.hidden"
            class="premium-metadata ml-1 self-center text-xs font-black tabular-nums"
            aria-hidden="true"
            >+{{ row.hidden }}</span
        >
    </span>
</template>
