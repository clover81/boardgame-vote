<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarCheck, CalendarSearch, Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import AvailabilityBestOption from '@/components/availability/AvailabilityBestOption.vue';
import AvailabilityDayTimeline from '@/components/availability/AvailabilityDayTimeline.vue';
import AvailabilityCelebration from '@/components/availability/AvailabilityCelebration.vue';
import AvailabilityEditor from '@/components/availability/AvailabilityEditor.vue';
import AvailabilityHeatCalendar, {
    type HeatDay,
} from '@/components/availability/AvailabilityHeatCalendar.vue';
import AvailabilityOptionCard, {
    type AvailabilityOption,
} from '@/components/availability/AvailabilityOptionCard.vue';
import AvailabilityProgressRing from '@/components/availability/AvailabilityProgressRing.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import type { AvailabilityRange, AvailabilityWindow } from '@/lib/availability';

interface PollSummary {
    id: number;
    name: string;
    description: string | null;
    status: 'open' | 'closed' | 'converted' | 'cancelled';
    accepts_responses: boolean;
    finished: boolean;
    revision: number;
    responses_close_label: string | null;
    responses_close_at: string | null;
    min_duration_minutes: number | null;
    total: number;
    responded: number;
}

const props = defineProps<{
    poll: PollSummary;
    organizer: string;
    windows: AvailabilityWindow[];
    me: {
        id: number;
        name: string;
        responded: boolean;
        unavailable: boolean;
        version: number;
        ranges: AvailabilityRange[];
    };
    heat: HeatDay[];
    options: AvailabilityOption[];
    meetupScheduled: boolean;
    saveUrl: string;
}>();

const subtitle = computed(() =>
    props.poll.accepts_responses
        ? props.poll.responses_close_label
            ? `${props.organizer} busca fecha · puedes responder hasta el ${props.poll.responses_close_label}`
            : `${props.organizer} busca fecha para quedar`
        : props.meetupScheduled
          ? `${props.organizer} ya ha elegido fecha`
          : props.poll.finished
            ? 'Ya han pasado todos los días propuestos'
            : `${props.organizer} está eligiendo fecha`,
);

const selectedDay = ref<number | null>(null);
const selectedWindow = computed(
    () =>
        props.windows.find((window) => window.id === selectedDay.value) ??
        props.windows.find(
            (window) => window.id === props.options[0]?.window,
        ) ??
        props.windows.find((window) => !window.past) ??
        props.windows[0] ??
        null,
);

// Celebración solo la primera vez que responde desde esta página.
const firstAnswer = ref(!props.me.responded);
const celebrate = ref(false);
function onSaved() {
    if (!firstAnswer.value) return;
    firstAnswer.value = false;
    celebrate.value = true;
}
</script>

<template>
    <Head :title="`¿Cuándo puedes? · ${poll.name}`" />

    <div
        class="clover-premium availability mx-auto box-border w-full max-w-3xl min-w-0 px-4 py-4 sm:px-6 sm:py-6"
    >
        <PhotoHero
            :title="poll.name"
            :subtitle="subtitle"
            kicker="Buscando fecha"
            :icon="CalendarSearch"
            :caption="`Hola, ${me.name}`"
        />

        <p
            v-if="meetupScheduled"
            class="premium-ideal mt-4 flex items-start gap-2 rounded-2xl px-4 py-3 text-sm font-bold"
        >
            <CalendarCheck class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            Ya hay fecha. {{ organizer }} te mandará la invitación a la sesión
            para que confirmes si vas.
        </p>
        <p
            v-else-if="!poll.accepts_responses"
            class="premium-pill mt-4 flex items-start gap-2 rounded-2xl px-4 py-3 text-sm font-bold"
        >
            <Lock class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <template v-if="poll.finished">
                Ya han pasado todos los días propuestos: la consulta ha
                terminado.
            </template>
            <template v-else>
                La consulta está cerrada. Te avisarán cuando haya sesión.
            </template>
        </p>

        <p
            v-if="poll.description"
            class="premium-metadata mt-4 text-sm whitespace-pre-line"
        >
            {{ poll.description }}
        </p>

        <div class="mt-4">
            <AvailabilityEditor
                :windows="windows"
                :ranges="me.ranges"
                :unavailable="me.unavailable"
                :responded="me.responded"
                :version="me.version"
                :revision="poll.revision"
                :save-url="saveUrl"
                :accepts-responses="poll.accepts_responses"
                @saved="onSaved"
            />
        </div>

        <AvailabilityCelebration
            :show="celebrate"
            :message="`¡Hecho! ${organizer} ya tiene tu disponibilidad. Te avisaremos cuando haya fecha.`"
            @done="celebrate = false"
        />

        <section
            class="premium-panel mt-4 rounded-2xl p-3 sm:p-5"
            aria-labelledby="av-group"
        >
            <h2 id="av-group" class="premium-heading text-lg font-black">
                Cómo va
            </h2>
            <AvailabilityProgressRing
                class="mt-2"
                :responded="poll.responded"
                :total="poll.total"
                :closes-at="poll.responses_close_at"
                :open="poll.accepts_responses"
            />
            <p class="premium-metadata mt-2 text-sm">
                Marcar disponibilidad no es confirmar asistencia: eso llega con
                la invitación a la sesión.
            </p>

            <div class="mt-3">
                <AvailabilityHeatCalendar
                    :windows="windows"
                    :heat="heat"
                    :total="poll.total"
                    :min-duration="poll.min_duration_minutes"
                    :selected="selectedWindow?.id"
                    :recommended="options[0]?.window"
                    @select="selectedDay = $event"
                />
                <div
                    v-if="selectedWindow"
                    class="mt-4 border-t border-[var(--premium-border)] pt-3"
                    data-guest-day-detail
                >
                    <p class="premium-heading mb-2 text-sm font-black">
                        {{ selectedWindow.label }} ·
                        {{ selectedWindow.start_time }}–{{
                            selectedWindow.end_label
                        }}
                    </p>
                    <AvailabilityDayTimeline
                        :window="selectedWindow"
                        :day="
                            heat.find(
                                (day) => day.window === selectedWindow!.id,
                            )
                        "
                        :people="[]"
                        :total="poll.total"
                    />
                </div>
            </div>

            <div v-if="options.length" class="mt-4 space-y-2">
                <h3 class="premium-heading text-base font-black">
                    Las mejores opciones por ahora
                </h3>
                <AvailabilityBestOption
                    :option="options[0]"
                    :total="poll.total"
                    :responded="poll.responded"
                    :provisional="
                        poll.accepts_responses && poll.responded < poll.total
                    "
                />
                <AvailabilityOptionCard
                    v-for="(option, index) in options.slice(1)"
                    :key="option.key"
                    :option="option"
                    :rank="index + 2"
                    :total="poll.total"
                    :responded="poll.responded"
                />
            </div>
            <p class="premium-metadata mt-3 text-xs">
                Solo {{ organizer }} ve quién puede cada día.
            </p>
        </section>
    </div>

    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
        hide-on-mobile
        hide-near-bottom
        :hide-near-bottom-distance="120"
    />
</template>
