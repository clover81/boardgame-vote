<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarCheck, CalendarSearch, Lock } from '@lucide/vue';
import { computed } from 'vue';
import AvailabilityEditor from '@/components/availability/AvailabilityEditor.vue';
import AvailabilityHeatCalendar, {
    type HeatDay,
} from '@/components/availability/AvailabilityHeatCalendar.vue';
import AvailabilityOptionCard, {
    type AvailabilityOption,
} from '@/components/availability/AvailabilityOptionCard.vue';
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
            />
        </div>

        <section
            class="premium-panel mt-4 rounded-2xl p-3 sm:p-5"
            aria-labelledby="av-group"
        >
            <h2 id="av-group" class="premium-heading text-lg font-black">
                Cómo va
            </h2>
            <p class="premium-metadata mt-1 text-sm">
                {{ poll.responded }} de {{ poll.total }} han respondido. Marcar
                disponibilidad no es confirmar asistencia: eso llega con la
                invitación a la sesión.
            </p>

            <div class="mt-3">
                <AvailabilityHeatCalendar
                    :windows="windows"
                    :heat="heat"
                    :total="poll.total"
                    :min-duration="poll.min_duration_minutes"
                />
            </div>

            <div v-if="options.length" class="mt-4 space-y-2">
                <h3 class="premium-heading text-base font-black">
                    Las mejores opciones por ahora
                </h3>
                <AvailabilityOptionCard
                    v-for="(option, index) in options"
                    :key="option.key"
                    :option="option"
                    :rank="index + 1"
                    :total="poll.total"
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
