<script setup lang="ts">
import { computed } from 'vue';
import { ArrowRight } from '@lucide/vue';
import { meetupTime, otherYear } from '@/lib/dashboard';

export interface InvitedMeetup {
    id: number;
    name: string;
    starts_on: string;
    first_game_time?: string | null;
    view: string;
    phase: string;
    action: string;
    pending?: boolean;
    url: string;
}

const props = withDefaults(
    defineProps<{
        meetups: InvitedMeetup[];
        title: string;
        headingId: string;
        hint?: string | null;
    }>(),
    { hint: null },
);

// Destaca la primera con algo pendiente (confirmar o votar); si no queda
// nada por hacer, todas van igual.
const highlighted = computed(
    () => props.meetups.find((meetup) => meetup.pending)?.id ?? null,
);

const longDate = new Intl.DateTimeFormat('es-ES', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});
const shortMonth = new Intl.DateTimeFormat('es-ES', { month: 'short' });
const today = new Date().toLocaleDateString('sv-SE');
const datedMeetups = computed(() =>
    props.meetups.map((meetup) => {
        const date = new Date(`${meetup.starts_on}T12:00:00`);
        const year = otherYear(meetup.starts_on, today);
        const time = meetupTime(meetup.first_game_time);
        return {
            ...meetup,
            day: date.getDate(),
            month: shortMonth.format(date).replace('.', ''),
            // «sábado, 4 de enero (de 2027) a las 17:00»
            dateLabel: `${longDate.format(date)}${year ? ` de ${year}` : ''}${time ? ` a las ${time}` : ''}`,
        };
    }),
);
</script>

<template>
    <!-- Sesiones de otros a las que te han invitado: cada una lleva a tu
         invitación personal, con sus fases. -->
    <section v-if="meetups.length" :aria-labelledby="headingId">
        <h2 :id="headingId" class="text-lg font-black text-foreground">
            {{ title }}
        </h2>
        <p v-if="hint" class="mt-1 text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <ul class="mt-3 space-y-2">
            <li
                v-for="meetup in datedMeetups"
                :key="meetup.id"
                class="rounded-2xl border border-border bg-card p-3"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-brand/10 leading-none text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                    >
                        <span class="text-[10px] font-bold uppercase">
                            {{ meetup.month }}
                        </span>
                        <span class="text-lg font-black">
                            {{ meetup.day }}
                        </span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span
                            class="block font-bold wrap-anywhere text-foreground"
                        >
                            {{ meetup.name }}
                        </span>
                        <span
                            class="block text-xs text-muted-foreground first-letter:uppercase"
                        >
                            {{ meetup.dateLabel }} ·
                            {{ meetup.phase }}
                        </span>
                    </span>
                </div>
                <a
                    :href="meetup.url"
                    class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold transition"
                    :class="
                        meetup.id === highlighted
                            ? 'clover-primary bg-brand text-white hover:bg-brand-hover'
                            : 'border border-border text-foreground hover:bg-muted'
                    "
                    referrerpolicy="no-referrer"
                >
                    {{ meetup.action }}
                    <ArrowRight class="size-4" aria-hidden="true" />
                </a>
            </li>
        </ul>
    </section>
</template>
