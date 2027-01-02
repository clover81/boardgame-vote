<script setup lang="ts">
import { Clock, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import AvailabilityMeeples from '@/components/availability/AvailabilityMeeples.vue';
import { durationLabel, peopleLabel } from '@/lib/availability';

export interface AvailabilityOption {
    key: string;
    window: number;
    from: number;
    to: number;
    start: string;
    end: string;
    day_label: string;
    short_day: string;
    time_label: string;
    duration_minutes: number;
    yes_count: number;
    maybe_count: number;
    yes?: number[];
    maybe?: number[];
    no?: number[];
    pending?: number[];
}

export interface OptionPerson {
    id: number;
    name: string;
    color: string | null;
}

/*
 * Una coincidencia: día, horas, duración y quién está. Con $people (el
 * organizador) se despliega quién puede, quién quizá, quién no y quién no
 * ha respondido; sin él (invitados), solo los números.
 */
const props = defineProps<{
    option: AvailabilityOption;
    rank: number;
    total: number;
    people?: Map<number, OptionPerson>;
    minDuration?: number | null;
}>();

const open = ref(false);
const best = computed(() => props.rank === 1);

const pick = (ids: number[] | undefined) =>
    (ids ?? [])
        .map((id) => props.people?.get(id))
        .filter((person): person is OptionPerson => person !== undefined);

const groups = computed(() => {
    if (!props.people) return [];
    const names = (ids: number[] | undefined) =>
        (ids ?? []).map((id) => props.people!.get(id)?.name ?? '—');

    return [
        { key: 'yes', title: 'Pueden', names: names(props.option.yes) },
        { key: 'maybe', title: 'Quizá', names: names(props.option.maybe) },
        { key: 'no', title: 'No pueden', names: names(props.option.no) },
        {
            key: 'pending',
            title: 'Sin responder',
            names: names(props.option.pending),
        },
    ].filter((group) => group.names.length > 0);
});
</script>

<template>
    <article
        class="rounded-2xl p-3 sm:p-4"
        :class="best ? 'av-best' : 'premium-card'"
        :data-option="option.key"
        :aria-label="`Opción ${rank}: ${option.day_label}, ${option.time_label}. ${peopleLabel(option.yes_count, option.maybe_count)} de ${total}.`"
    >
        <div class="flex items-start gap-3">
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-black"
                :class="best ? 'av-star' : 'premium-pill'"
                aria-hidden="true"
            >
                <Star v-if="best" class="size-4 fill-current" />
                <template v-else>{{ rank }}</template>
            </span>
            <div class="min-w-0 flex-1">
                <p
                    v-if="best"
                    class="premium-metadata text-xs font-black tracking-wide uppercase"
                >
                    La que mejor encaja
                </p>
                <h3 class="premium-heading text-base font-black wrap-anywhere">
                    {{ option.day_label }}
                </h3>
                <p
                    class="premium-heading flex flex-wrap items-center gap-x-2 text-sm font-bold"
                >
                    <span class="tabular-nums">{{ option.time_label }}</span>
                    <span
                        class="premium-metadata inline-flex items-center gap-1 font-semibold"
                    >
                        <Clock class="size-3.5" aria-hidden="true" />{{
                            durationLabel(option.duration_minutes)
                        }}
                    </span>
                </p>
                <p class="mt-1 text-sm font-bold">
                    {{ peopleLabel(option.yes_count, option.maybe_count) }}
                    <span class="premium-metadata font-semibold"
                        >de {{ total }}</span
                    >
                </p>
                <!-- Con nombres, tocar los meeples despliega quién es quién.
                     Es un atajo táctil: el control accesible es «Ver quién
                     puede», así que este queda fuera del foco y del árbol. -->
                <button
                    v-if="people"
                    type="button"
                    class="mt-2 -ml-1 block rounded-xl p-1 text-left"
                    tabindex="-1"
                    aria-hidden="true"
                    data-meeples-toggle
                    @click="open = !open"
                >
                    <AvailabilityMeeples
                        :total="total"
                        :yes-count="option.yes_count"
                        :maybe-count="option.maybe_count"
                        :yes="people ? pick(option.yes) : null"
                        :maybe="people ? pick(option.maybe) : null"
                        :rest="
                            people
                                ? pick([
                                      ...(option.no ?? []),
                                      ...(option.pending ?? []),
                                  ])
                                : null
                        "
                    />
                </button>
                <AvailabilityMeeples
                    v-else
                    class="mt-2"
                    :total="total"
                    :yes-count="option.yes_count"
                    :maybe-count="option.maybe_count"
                />
            </div>
        </div>

        <template v-if="people">
            <button
                type="button"
                class="premium-metadata mt-2 min-h-11 text-sm font-bold underline-offset-2 hover:underline"
                :aria-expanded="open"
                @click="open = !open"
            >
                {{ open ? 'Ocultar quién' : 'Ver quién puede' }}
            </button>
            <dl v-if="open" class="mt-1 space-y-2">
                <div
                    v-for="group in groups"
                    :key="group.key"
                    class="flex flex-wrap items-start gap-x-2 gap-y-1"
                >
                    <dt
                        class="flex min-w-[7.5rem] items-center gap-1.5 text-xs font-black uppercase"
                    >
                        <span
                            class="av-dot inline-block size-3 rounded-full"
                            :data-state="group.key"
                            aria-hidden="true"
                        />{{ group.title }}
                    </dt>
                    <dd
                        class="min-w-0 flex-1 text-sm font-semibold wrap-anywhere"
                    >
                        {{ group.names.join(', ') }}
                    </dd>
                </div>
            </dl>
        </template>

        <div v-if="$slots.default" class="mt-3">
            <slot />
        </div>
    </article>
</template>
