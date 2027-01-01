<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CalendarSearch,
    Copy,
    MessageCircle,
    Pencil,
    RefreshCw,
    UserRoundPen,
    X,
} from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import AvailabilityConfirm from '@/components/availability/AvailabilityConfirm.vue';
import AvailabilityDayTimeline from '@/components/availability/AvailabilityDayTimeline.vue';
import AvailabilityEditor from '@/components/availability/AvailabilityEditor.vue';
import AvailabilityHeatCalendar, {
    type HeatDay,
} from '@/components/availability/AvailabilityHeatCalendar.vue';
import AvailabilityOptionCard, {
    type AvailabilityOption,
} from '@/components/availability/AvailabilityOptionCard.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    durationLabel,
    type AvailabilityRange,
    type AvailabilityWindow,
} from '@/lib/availability';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';

interface Participant {
    id: number;
    name: string;
    color: string | null;
    player_id: number | null;
    is_organizer: boolean;
    responded: boolean;
    unavailable: boolean;
    answered_by_organizer: boolean;
    version: number;
    ranges: AvailabilityRange[];
    link: string | null;
}

interface PollSummary {
    id: number;
    name: string;
    description: string | null;
    status: 'open' | 'closed' | 'converted' | 'cancelled';
    accepts_responses: boolean;
    finished: boolean;
    revision: number;
    min_duration_minutes: number | null;
    responses_close_label: string | null;
    meetup_id: number | null;
    total: number;
    responded: number;
}

const props = defineProps<{
    poll: PollSummary;
    windows: AvailabilityWindow[];
    participants: Participant[];
    options: AvailabilityOption[];
    heat: HeatDay[];
    meetup: { id: number; name: string; status: string } | null;
    organizer: string;
}>();

const people = computed(
    () =>
        new Map(
            props.participants.map((participant) => [
                participant.id,
                {
                    id: participant.id,
                    name: participant.is_organizer
                        ? `${participant.name} (tú)`
                        : participant.name,
                },
            ]),
        ),
);
const me = computed(
    () =>
        props.participants.find((participant) => participant.is_organizer) ??
        null,
);
const guests = computed(() =>
    props.participants.filter((participant) => !participant.is_organizer),
);
const editing = ref<number | null>(null);
const editingParticipant = computed(
    () =>
        props.participants.find(
            (participant) => participant.id === editing.value,
        ) ?? null,
);
const editorAnchor = ref<HTMLElement | null>(null);
const showAll = ref(false);
const copied = ref<number | null>(null);
const selectedDay = ref<number | null>(
    props.options[0]?.window ??
        props.windows.find((window) => !window.past)?.id ??
        props.windows[0]?.id ??
        null,
);
const selectedWindow = computed(
    () =>
        props.windows.find((window) => window.id === selectedDay.value) ?? null,
);
const visibleOptions = computed(() =>
    showAll.value ? props.options : props.options.slice(0, 4),
);
const canConvert = computed(
    () => props.poll.meetup_id === null && props.poll.status !== 'cancelled',
);
const progress = computed(() =>
    props.poll.total
        ? Math.round((props.poll.responded / props.poll.total) * 100)
        : 0,
);

const statusLabel = computed(
    () =>
        ({
            open: 'Abierta',
            closed: 'Cerrada',
            converted: 'Ya es una sesión',
            cancelled: 'Cancelada',
        })[props.poll.status],
);

const subtitle = computed(() => {
    const parts = [
        `${props.poll.responded} de ${props.poll.total} han respondido`,
    ];
    if (props.poll.min_duration_minutes)
        parts.push(`mínimo ${durationLabel(props.poll.min_duration_minutes)}`);
    if (props.poll.status === 'open' && props.poll.responses_close_label)
        parts.push(`hasta el ${props.poll.responses_close_label}`);

    return parts.join(' · ');
});

function statusOf(participant: Participant) {
    if (!participant.responded)
        return { key: 'pending', text: 'Sin responder' };
    if (participant.unavailable)
        return { key: 'no', text: 'No puede ningún día' };
    if (participant.answered_by_organizer)
        return { key: 'yes', text: 'Lo marcaste tú' };

    return { key: 'yes', text: 'Ha respondido' };
}

async function edit(participant: Participant) {
    editing.value = participant.id;
    await nextTick();
    editorAnchor.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    editorAnchor.value?.focus({ preventScroll: true });
}

function whatsapp(participant: Participant) {
    const text = `¡Hola, ${participant.name}! Estoy buscando fecha para «${props.poll.name}». ¿Me marcas cuándo puedes? ${participant.link}`;

    return `https://wa.me/?text=${encodeURIComponent(text)}`;
}

async function copy(participant: Participant) {
    if (!participant.link) return;
    try {
        await navigator.clipboard.writeText(participant.link);
        copied.value = participant.id;
        window.setTimeout(
            () =>
                (copied.value =
                    copied.value === participant.id ? null : copied.value),
            2500,
        );
    } catch {
        window.prompt('Copia el enlace', participant.link);
    }
}

function action(path: string, method: 'patch' | 'post' | 'delete' = 'patch') {
    router[method](
        `/availability/${props.poll.id}${path}`,
        {},
        { preserveScroll: true },
    );
}

function convertUrl(option: AvailabilityOption) {
    return `/availability/${props.poll.id}/convert?opcion=${encodeURIComponent(option.key)}`;
}
</script>

<template>
    <Head :title="`${poll.name} · Buscando fecha`" />

    <div
        class="clover-premium meetup-premium availability mx-auto box-border w-full max-w-5xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <Link
            data-back-link
            href="/meetups"
            class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
            >← Sesiones</Link
        >

        <PhotoHero
            class="mt-3"
            :title="poll.name"
            :subtitle="subtitle"
            kicker="Buscando fecha"
            :icon="CalendarSearch"
        />

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <span
                class="availability-badge inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-black"
                :data-status="poll.status"
            >
                <CalendarSearch class="size-3.5" aria-hidden="true" />{{
                    statusLabel
                }}
            </span>
            <span
                class="av-track relative h-2 min-w-24 flex-1 overflow-hidden rounded-full"
                role="progressbar"
                :aria-valuenow="progress"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="`${poll.responded} de ${poll.total} han respondido`"
            >
                <span
                    class="av-yes absolute inset-y-0 left-0 rounded-full"
                    :style="{ width: `${progress}%` }"
                />
            </span>
        </div>

        <div
            v-if="poll.status === 'open' || poll.status === 'closed'"
            class="mt-3 flex flex-wrap gap-2"
        >
            <Link
                :href="`/availability/${poll.id}/edit`"
                class="premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-xl px-3 text-sm font-bold"
            >
                <Pencil class="size-4" aria-hidden="true" />Editar
            </Link>
            <button
                v-if="poll.status === 'open'"
                type="button"
                class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                @click="action('/close')"
            >
                Cerrar respuestas
            </button>
            <button
                v-else-if="!poll.finished"
                type="button"
                class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                @click="action('/reopen')"
            >
                Reabrir
            </button>
            <AvailabilityConfirm
                label="Cancelar"
                title="Cancelar la consulta"
                description="Los enlaces dejarán de funcionar. Las respuestas se conservan por si la eliminas después."
                confirm="Cancelar consulta"
                danger
                @confirmed="action('/cancel')"
            />
        </div>
        <div v-else-if="poll.status === 'cancelled'" class="mt-3">
            <AvailabilityConfirm
                label="Eliminar"
                title="Eliminar la consulta"
                description="Se borran la consulta y todas las respuestas. No se puede deshacer."
                confirm="Eliminar"
                danger
                @confirmed="action('', 'delete')"
            />
        </div>

        <p
            v-if="
                poll.finished &&
                (poll.status === 'open' || poll.status === 'closed')
            "
            class="premium-pill mt-3 rounded-2xl px-4 py-3 text-sm font-bold"
            data-finished
        >
            Ya han pasado todos los días propuestos: no se aceptan respuestas.
            Edita la consulta para proponer días nuevos.
        </p>

        <p
            v-if="meetup"
            class="premium-ideal mt-4 flex flex-wrap items-center gap-2 rounded-2xl px-4 py-3 text-sm font-bold"
        >
            <CalendarCheck class="size-5 shrink-0" aria-hidden="true" />
            <span class="min-w-0 flex-1"
                >Ya es una sesión: «{{ meetup.name }}».</span
            >
            <Link
                :href="`/meetups/${meetup.id}`"
                class="premium-primary inline-flex min-h-11 items-center rounded-xl px-3 font-black"
                >Ver la sesión</Link
            >
        </p>

        <div
            class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]"
        >
            <section class="space-y-2" aria-labelledby="best-options">
                <h2
                    id="best-options"
                    class="premium-heading text-lg font-black"
                >
                    Mejores opciones
                </h2>
                <p
                    v-if="!options.length"
                    class="premium-pill rounded-2xl px-4 py-3 text-sm font-semibold"
                >
                    {{
                        poll.responded
                            ? 'Aún no coinciden los horarios. Prueba a añadir días o a quitar la duración mínima.'
                            : 'En cuanto respondan, aquí verás cuándo coincidís más.'
                    }}
                </p>
                <AvailabilityOptionCard
                    v-for="(option, index) in visibleOptions"
                    :key="option.key"
                    :option="option"
                    :rank="index + 1"
                    :total="poll.total"
                    :people="people"
                >
                    <Link
                        v-if="canConvert"
                        :href="convertUrl(option)"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl px-4 text-sm font-black"
                        :class="
                            index === 0 ? 'premium-primary' : 'premium-outline'
                        "
                    >
                        Crear sesión con esta opción
                    </Link>
                </AvailabilityOptionCard>
                <button
                    v-if="options.length > 4"
                    type="button"
                    class="premium-outline min-h-11 w-full rounded-xl text-sm font-bold"
                    @click="showAll = !showAll"
                >
                    {{
                        showAll
                            ? 'Ver menos'
                            : `Ver ${options.length - 4} opciones más`
                    }}
                </button>
            </section>

            <section
                class="premium-panel h-fit rounded-2xl p-3 sm:p-5"
                aria-labelledby="heat"
            >
                <h2 id="heat" class="premium-heading text-lg font-black">
                    Calendario de coincidencias
                </h2>
                <p class="premium-metadata mt-1 text-sm">
                    Cuanto más intenso, más gente a la vez. Toca un día para
                    verlo por horas.
                </p>
                <div class="mt-3">
                    <AvailabilityHeatCalendar
                        :windows="windows"
                        :heat="heat"
                        :total="poll.total"
                        :min-duration="poll.min_duration_minutes"
                        :selected="selectedDay"
                        @select="selectedDay = $event"
                    />
                </div>
                <div
                    v-if="selectedWindow"
                    class="mt-4 border-t border-[var(--premium-border)] pt-3"
                >
                    <p class="premium-heading mb-2 text-base font-black">
                        {{ selectedWindow.label }}
                        <span class="premium-metadata text-sm font-semibold"
                            >· {{ selectedWindow.start_time }}–{{
                                selectedWindow.end_label
                            }}</span
                        >
                    </p>
                    <AvailabilityDayTimeline
                        :window="selectedWindow"
                        :day="
                            heat.find(
                                (day) => day.window === selectedWindow!.id,
                            )
                        "
                        :people="
                            participants.map((p) => ({
                                ...p,
                                name: people.get(p.id)!.name,
                            }))
                        "
                        :total="poll.total"
                    />
                </div>
            </section>
        </div>

        <section
            v-if="me"
            class="premium-panel mt-4 rounded-2xl p-3 sm:p-5"
            aria-labelledby="my-availability"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2
                        id="my-availability"
                        class="premium-heading text-lg font-black"
                    >
                        Tu disponibilidad
                    </h2>
                    <p class="premium-metadata text-sm font-semibold">
                        {{
                            me.responded
                                ? me.unavailable
                                    ? 'No puedes ningún día.'
                                    : 'Ya la has marcado.'
                                : 'Márcala tú también: cuenta como los demás.'
                        }}
                    </p>
                </div>
                <button
                    v-if="editing !== me.id && poll.accepts_responses"
                    type="button"
                    class="premium-primary min-h-11 rounded-xl px-4 text-sm font-black"
                    data-edit-self
                    @click="edit(me)"
                >
                    {{ me.responded ? 'Cambiar' : 'Marcar mi disponibilidad' }}
                </button>
            </div>
        </section>

        <section
            v-if="editingParticipant"
            ref="editorAnchor"
            tabindex="-1"
            class="mt-4 scroll-mt-4 outline-none"
            aria-labelledby="editor-title"
        >
            <div class="mb-2 flex items-center justify-between gap-2">
                <h2
                    id="editor-title"
                    class="premium-heading text-lg font-black"
                >
                    {{
                        editingParticipant.is_organizer
                            ? 'Tu disponibilidad'
                            : `Disponibilidad de ${editingParticipant.name}`
                    }}
                </h2>
                <button
                    type="button"
                    class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                    aria-label="Cerrar el editor"
                    @click="editing = null"
                >
                    <X class="size-5" aria-hidden="true" />
                </button>
            </div>
            <p
                v-if="!editingParticipant.is_organizer"
                class="premium-pill mb-3 rounded-2xl px-4 py-3 text-sm font-semibold"
            >
                Márcala si {{ editingParticipant.name }} te la ha dicho por otro
                medio. Podrá cambiarla con su enlace.
            </p>
            <AvailabilityEditor
                :key="editingParticipant.id"
                :windows="windows"
                :ranges="editingParticipant.ranges"
                :unavailable="editingParticipant.unavailable"
                :responded="editingParticipant.responded"
                :version="editingParticipant.version"
                :revision="poll.revision"
                :save-url="`/availability/${poll.id}/participants/${editingParticipant.id}`"
                :accepts-responses="poll.accepts_responses"
                :subject="
                    editingParticipant.is_organizer
                        ? null
                        : editingParticipant.name
                "
                sticky-offset="calc(var(--bottom-nav-offset, 0px) + 0.5rem)"
            />
        </section>

        <section
            class="premium-panel mt-4 rounded-2xl p-3 sm:p-5"
            aria-labelledby="guests"
        >
            <h2 id="guests" class="premium-heading text-lg font-black">
                Invitados
            </h2>
            <p class="premium-metadata mt-1 text-sm">
                Cada enlace es personal: envíaselo solo a esa persona.
            </p>
            <ul class="mt-3 divide-y divide-[var(--premium-border)]">
                <li
                    v-for="guest in guests"
                    :key="guest.id"
                    class="flex flex-wrap items-center gap-2 py-2.5"
                    :data-guest="guest.id"
                >
                    <MeepleIcon
                        :class="[
                            'size-5 shrink-0',
                            playerMeepleColor(guest.name, guest.color),
                        ]"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span
                            :class="[
                                'block text-sm font-black wrap-anywhere',
                                playerNameColor(guest.name, guest.color),
                            ]"
                            >{{ guest.name }}</span
                        >
                        <span
                            class="premium-metadata flex items-center gap-1.5 text-xs font-semibold"
                        >
                            <span
                                class="av-dot inline-block size-2.5 rounded-full"
                                :data-state="statusOf(guest).key"
                                aria-hidden="true"
                            />{{ statusOf(guest).text }}
                        </span>
                    </span>
                    <span class="flex flex-wrap gap-1.5">
                        <template v-if="guest.link && poll.accepts_responses">
                            <a
                                :href="whatsapp(guest)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                                :aria-label="`Enviar su enlace a ${guest.name} por WhatsApp`"
                            >
                                <MessageCircle
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </a>
                            <button
                                type="button"
                                class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                                :aria-label="
                                    copied === guest.id
                                        ? 'Enlace copiado'
                                        : `Copiar el enlace de ${guest.name}`
                                "
                                @click="copy(guest)"
                            >
                                <Copy
                                    v-if="copied !== guest.id"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                <span v-else class="text-xs font-black">✓</span>
                            </button>
                        </template>
                        <button
                            v-if="poll.accepts_responses"
                            type="button"
                            class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                            :aria-label="`Marcar la disponibilidad de ${guest.name}`"
                            @click="edit(guest)"
                        >
                            <UserRoundPen class="size-5" aria-hidden="true" />
                        </button>
                        <button
                            v-if="guest.link && poll.accepts_responses"
                            type="button"
                            class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                            :aria-label="`Enlace nuevo para ${guest.name}: el anterior dejará de funcionar`"
                            @click="
                                action(`/participants/${guest.id}/link`, 'post')
                            "
                        >
                            <RefreshCw class="size-4" aria-hidden="true" />
                        </button>
                    </span>
                </li>
            </ul>
        </section>
    </div>

    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
        hide-on-mobile
        hide-near-bottom
        :hide-near-bottom-distance="96"
    />
</template>
