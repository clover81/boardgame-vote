<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarClock,
    Check,
    Clock,
    Lock,
    Redo2,
    UsersRound,
    Vote,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    currentJourneyPhase,
    daysUntil,
    longDashboardDate,
    meetupProgressRows,
    whenLabel,
} from '@/lib/dashboard';
import { meetupNextStep } from '@/lib/meetup-next-step';
import { meetupStatusLabels } from '@/lib/meetup-status';
import type { DashboardNextMeetup } from '@/types/dashboard';
import type { JourneyStep } from '@/types/meetup-journey';

const props = defineProps<{
    meetup: DashboardNextMeetup;
    today: string;
}>();

const nextStep = computed(() =>
    meetupNextStep(
        props.meetup,
        props.meetup.polls,
        props.meetup.journey,
        'dashboard',
    ),
);

const currentPhase = computed(() => currentJourneyPhase(props.meetup.journey));

const progressRows = computed(() => meetupProgressRows(props.meetup));

// Los iconos son decorativos: el estado se dice también en texto. La fase
// actual ya la anuncia aria-current.
const stepStatusLabels: Partial<Record<JourneyStep['status'], string>> = {
    done: 'completada',
    locked: 'bloqueada',
    skipped: 'no habrá',
};

const stepIcon = (step: JourneyStep) => {
    if (step.status === 'done') return Check;
    if (step.status === 'skipped') return Redo2;
    if (step.status === 'locked') return Lock;

    return null;
};
</script>

<template>
    <article
        class="dashboard-hero relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-hero-deep via-hero-mid to-hero-end p-5 text-white shadow-lg shadow-hero-deep/20 sm:p-7"
    >
        <!-- Brillos que respiran despacio: dan vida sin distraer. -->
        <div
            class="dashboard-hero-glow pointer-events-none absolute -top-24 -right-20 size-64 rounded-full bg-highlight/20 blur-3xl"
            aria-hidden="true"
        ></div>
        <div
            class="dashboard-hero-glow dashboard-hero-glow-late pointer-events-none absolute -bottom-28 -left-16 size-56 rounded-full bg-brand/40 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative">
            <div
                class="flex flex-wrap items-center gap-2 text-xs font-bold tracking-wide uppercase"
            >
                <span
                    class="rounded-full bg-white/15 px-2.5 py-1 text-white ring-1 ring-white/25"
                >
                    {{ whenLabel(meetup.starts_on, today) }}
                </span>
                <span class="text-white/90">{{
                    daysUntil(meetup.starts_on, today) < 0
                        ? 'Pendiente de cerrar'
                        : 'Próxima sesión'
                }}</span>
                <span
                    v-if="meetup.status === 'draft'"
                    class="rounded-full bg-white/15 px-2.5 py-1"
                >
                    {{ meetupStatusLabels.draft }}
                </span>
            </div>

            <h2
                id="next-meetup-heading"
                class="mt-3 text-2xl leading-tight font-black sm:text-3xl"
            >
                {{ meetup.name }}
            </h2>

            <p
                class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-white/95"
            >
                <span
                    class="inline-flex items-center gap-1.5 first-letter:uppercase"
                >
                    <CalendarClock class="size-4" />
                    {{ longDashboardDate(meetup.starts_on) }}
                </span>
                <span
                    v-if="meetup.first_game_time"
                    class="inline-flex items-center gap-1.5"
                >
                    <Clock class="size-4" />
                    {{ meetup.first_game_time.slice(0, 5) }}
                </span>
            </p>

            <!-- Asistencia o votos -->
            <div v-if="progressRows.length" class="mt-4 space-y-3">
                <div v-for="row in progressRows" :key="row.key">
                    <div
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span
                            class="inline-flex items-center gap-1.5 font-semibold"
                        >
                            <component
                                :is="row.voting ? Vote : UsersRound"
                                class="size-4 shrink-0"
                            />
                            {{ row.label }}
                        </span>
                        <span
                            v-if="!row.voting"
                            class="shrink-0 rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-bold text-white ring-1 ring-white/25"
                        >
                            {{ meetup.attending_count }}
                            {{
                                meetup.attending_count === 1
                                    ? 'viene'
                                    : 'vienen'
                            }}
                        </span>
                    </div>
                    <div
                        class="mt-2 h-2 overflow-hidden rounded-full bg-white/15"
                        role="progressbar"
                        :aria-valuenow="row.rate"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="row.aria"
                    >
                        <div
                            class="h-full rounded-full bg-highlight transition-[width]"
                            :style="{ width: `${row.rate}%` }"
                        ></div>
                    </div>
                </div>
            </div>

            <!-- Fases -->
            <ol
                v-if="meetup.journey"
                class="mt-4 grid grid-cols-4 gap-1.5 sm:mt-6"
                aria-label="Fases de la sesión"
            >
                <li
                    v-for="step in meetup.journey.steps"
                    :key="step.key"
                    class="min-w-0"
                    :aria-current="
                        step.status === 'current' ? 'step' : undefined
                    "
                >
                    <div
                        class="h-1.5 rounded-full"
                        :class="{
                            'bg-highlight':
                                step.status === 'done' ||
                                step.status === 'current',
                            'bg-white/20':
                                step.status === 'locked' ||
                                step.status === 'skipped',
                            'animate-pulse motion-reduce:animate-none':
                                step.status === 'current',
                        }"
                    ></div>
                    <p
                        class="mt-2 flex items-center gap-1 truncate text-xs max-sm:sr-only"
                        :class="
                            step.status === 'current'
                                ? 'font-bold text-white'
                                : 'text-white/90'
                        "
                    >
                        <component
                            :is="stepIcon(step)"
                            v-if="stepIcon(step)"
                            class="size-3 shrink-0"
                        />
                        <span class="truncate">{{ step.label }}</span>
                        <span
                            v-if="stepStatusLabels[step.status]"
                            class="sr-only"
                            >({{ stepStatusLabels[step.status] }})</span
                        >
                    </p>
                </li>
            </ol>
            <!-- En el móvil no caben las cuatro etiquetas: solo la fase actual. -->
            <p v-if="currentPhase" class="mt-2 text-xs text-white/90 sm:hidden">
                Fase {{ currentPhase.index }} de {{ currentPhase.total }}:
                <strong class="font-bold text-white">{{
                    currentPhase.label
                }}</strong>
                <template v-if="currentPhase.next">
                    · después, {{ currentPhase.next }}
                </template>
            </p>

            <!-- Siguiente paso -->
            <div
                v-if="nextStep"
                class="dashboard-hero-step mt-4 rounded-2xl bg-black/15 p-3.5 ring-1 ring-white/10 sm:mt-6 sm:p-4"
            >
                <p
                    class="text-xs font-bold tracking-wide text-white/90 uppercase"
                >
                    Siguiente paso
                </p>
                <p class="mt-1 text-sm leading-relaxed">
                    {{ nextStep.text }}
                </p>
                <div
                    class="mt-3 flex flex-col gap-2 sm:mt-4 sm:flex-row sm:flex-wrap"
                >
                    <div
                        v-if="nextStep.links"
                        class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap"
                    >
                        <Link
                            v-for="link in nextStep.links"
                            :key="link.href"
                            :href="link.href"
                            class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-highlight px-3 py-2 text-center text-sm leading-tight font-black text-black transition hover:brightness-95 sm:px-4"
                        >
                            {{ link.label }}
                            <ArrowRight class="size-4 shrink-0" />
                        </Link>
                    </div>
                    <Link
                        v-if="
                            !nextStep.links && nextStep.href && nextStep.label
                        "
                        :href="nextStep.href"
                        :method="nextStep.method ?? 'get'"
                        :data="nextStep.data"
                        :as="nextStep.method ? 'button' : 'a'"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-highlight px-4 py-2 text-center text-sm leading-tight font-black text-black transition hover:brightness-95"
                    >
                        {{ nextStep.label }}
                        <ArrowRight class="size-4" />
                    </Link>
                    <Link
                        :href="`/meetups/${meetup.id}?from=dashboard`"
                        class="dashboard-hero-secondary inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-white/10 px-4 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                    >
                        Ver sesión
                    </Link>
                </div>
            </div>
        </div>
    </article>
</template>
