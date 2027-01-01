<script setup lang="ts">
import { backLabel } from '@/lib/back-link';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PlayerQuickAddDialog from '@/components/players/PlayerQuickAddDialog.vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import {
    CalendarHeart,
    CalendarSearch,
    ChevronDown,
    ChevronRight,
    Moon,
    SlidersHorizontal,
    Sun,
    Utensils,
    UsersRound,
} from '@lucide/vue';
import PhotoHero from '@/components/PhotoHero.vue';
import MeetupOptionalSchedule from '@/components/MeetupOptionalSchedule.vue';
import AlertError from '@/components/AlertError.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import { withPlayer } from '@/lib/player-quick-add';

interface Player {
    id: number;
    name: string;
    color: string | null;
}

interface MeetupFields {
    name: string;
    starts_on: string;
    first_game_time: string;
    has_second_game: boolean;
    second_game_time: string;
    has_dinner: boolean;
    dinner_time: string;
    description: string;
    response_deadline_at: string;
    notify_by_email: boolean;
    player_ids: number[];
}

const props = defineProps<{
    players: Player[];
    today: string;
    submissionKey: string;
    initial?: MeetupFields;
    editingId?: number;
    duplicating?: boolean;
    duplicatingFromId?: number;
    lockedActivities?: boolean;
    protectedPlayerIds?: number[];
    hasResponses?: boolean;
}>();

const guestsHeading = ref<HTMLHeadingElement | null>(null);
const returnToAttendance = ref(false);
const confirmationsHeading = ref<HTMLHeadingElement | null>(null);
const moreOpen = ref(false);

onMounted(() => {
    if (!props.editingId) return;

    const fragment = window.location.hash;
    if (fragment === '#invitados') {
        returnToAttendance.value = true;
        guestsHeading.value?.focus({ preventScroll: true });
    } else if (fragment === '#confirmaciones') {
        moreOpen.value = true;
        confirmationsHeading.value?.focus({ preventScroll: true });
    }
});

const form = useForm({
    name: 'Sesión de juegos',
    starts_on: props.today,
    first_game_time: '',
    has_second_game: true,
    second_game_time: '',
    has_dinner: true,
    dinner_time: '',
    description: '',
    response_deadline_at: '',
    notify_by_email: true,
    submission_key: props.submissionKey,
    player_ids: [] as number[],
    ...props.initial,
    confirm_schedule_change: false,
});

// Abierto de entrada si algo de dentro no está como de costumbre.
if (
    form.description.trim() ||
    form.response_deadline_at ||
    !form.notify_by_email
) {
    moreOpen.value = true;
}

// Un error en un campo plegado tiene que verse.
watch(
    () =>
        !!(
            form.errors.description ||
            form.errors.response_deadline_at ||
            form.errors.notify_by_email
        ),
    (hidden) => {
        if (hidden) moreOpen.value = true;
    },
);

/** Resumen de lo plegado, para saber qué hay sin abrirlo. */
const moreSummary = computed(() =>
    [
        form.description.trim()
            ? 'Con información para tus amigos'
            : 'Información para tus amigos',
        form.response_deadline_at ? 'Con fecha límite' : 'Sin fecha límite',
        form.notify_by_email ? 'Te avisamos al responder' : 'Sin avisos',
    ].join(' · '),
);

const scheduleChanged = computed(() => {
    const initial = props.initial;

    return (
        !!props.editingId &&
        !!initial &&
        (form.starts_on !== initial.starts_on ||
            form.first_game_time !== initial.first_game_time ||
            form.second_game_time !== initial.second_game_time ||
            form.dinner_time !== initial.dinner_time)
    );
});

const requiresScheduleConfirmation = computed(
    () =>
        scheduleChanged.value &&
        (props.hasResponses || !!form.errors.confirm_schedule_change),
);

/** Qué falta para poder guardar; se muestra junto al botón fijo del móvil. */
const submitHint = computed((): string | null => {
    if (!form.name.trim()) return 'Ponle un nombre a la sesión.';
    if (!form.starts_on) return 'Elige el día.';
    if (!form.player_ids.length) return 'Invita al menos a una persona.';
    if (requiresScheduleConfirmation.value && !form.confirm_schedule_change)
        return 'Confirma que avisarás del cambio de horario.';
    return null;
});

watch(
    () => [
        form.starts_on,
        form.first_game_time,
        form.second_game_time,
        form.dinner_time,
    ],
    () => {
        form.confirm_schedule_change = false;
    },
);

const protectedIds = computed(() => props.protectedPlayerIds ?? []);

const title = computed(() =>
    props.editingId
        ? 'Editar sesión'
        : props.duplicating
          ? 'Duplicar sesión'
          : 'Nueva sesión de juegos',
);

const backUrl = computed(() => {
    if (props.duplicatingFromId) return `/meetups/${props.duplicatingFromId}`;
    if (!props.editingId) return '/meetups';

    return `/meetups/${props.editingId}${returnToAttendance.value ? '#asistencia' : ''}`;
});

const connectionError = ref('');

const toggleAll = () => {
    form.player_ids =
        form.player_ids.length === playerList.value.length
            ? [...protectedIds.value]
            : playerList.value.map((player) => player.id);
};

const togglePlayer = (id: number) => {
    if (protectedIds.value.includes(id)) return;

    form.player_ids = form.player_ids.includes(id)
        ? form.player_ids.filter((value) => value !== id)
        : [...form.player_ids, id];
};

// Jugadores añadidos desde este formulario: la respuesta de cada alta los
// trae y se muestran sin recargar la lista, aunque se corte la conexión.
const addedPlayers = ref<Player[]>([]);
const playerList = computed(() =>
    addedPlayers.value.reduce(
        (list, player) => withPlayer(list, player),
        props.players,
    ),
);

// El jugador recién añadido aparece en la lista y queda invitado.
const invitePlayer = (player: Player) => {
    addedPlayers.value = withPlayer(addedPlayers.value, player);
    if (!form.player_ids.includes(player.id))
        form.player_ids = [...form.player_ids, player.id];
};

const submit = () => {
    if (
        form.processing ||
        (requiresScheduleConfirmation.value && !form.confirm_schedule_change)
    )
        return;

    connectionError.value = '';

    const options = {
        preserveScroll: 'errors' as const,
        onNetworkError: () => {
            connectionError.value =
                'No hemos podido confirmar el guardado. Revisa tu conexión y vuelve a intentarlo.';
            return false as const;
        },
    };

    if (props.editingId) {
        const destination = returnToAttendance.value
            ? '?volver=asistencia'
            : '';
        form.patch(`/meetups/${props.editingId}${destination}`, options);
    } else {
        form.post('/meetups', options);
    }
};

// Utilizar la fecha de España proporcionada por Laravel.
// Los cálculos UTC evitan desplazamientos de día por zona horaria.
const upcomingDate = (weekday: number): string => {
    const date = new Date(props.today + 'T00:00:00Z');
    const distance = (weekday - date.getUTCDay() + 7) % 7;

    date.setUTCDate(date.getUTCDate() + distance);

    return date.toISOString().slice(0, 10);
};

const quickDates = computed(() =>
    [
        { label: 'Hoy', value: props.today },
        { label: 'Viernes', value: upcomingDate(5) },
        { label: 'Sábado', value: upcomingDate(6) },
        { label: 'Domingo', value: upcomingDate(0) },
    ]
        .filter(
            (option, index, options) =>
                options.findIndex((item) => item.value === option.value) ===
                index,
        )
        .sort((a, b) => a.value.localeCompare(b.value)),
);

const shortDate = (value: string): string =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(value + 'T00:00:00Z'));

// «Otro día» abre el calendario; con un atajo elegido no hace falta.
const isQuickDate = computed(() =>
    quickDates.value.some((option) => option.value === form.starts_on),
);
const otherDayOpen = ref(!isQuickDate.value);
const otherDateInput = ref<HTMLInputElement | null>(null);

const chooseQuickDate = (value: string) => {
    form.starts_on = value;
    otherDayOpen.value = false;
};

const chooseOtherDay = async () => {
    otherDayOpen.value = true;
    await nextTick();
    otherDateInput.value?.focus();
    try {
        otherDateInput.value?.showPicker?.();
    } catch {
        // Algunos navegadores solo lo abren con un toque directo.
    }
};

watch(
    () => form.errors.starts_on,
    (error) => {
        if (error) otherDayOpen.value = true;
    },
);

const selectedDateLabel = computed(() =>
    form.starts_on
        ? new Intl.DateTimeFormat('es-ES', {
              dateStyle: 'full',
              timeZone: 'UTC',
          }).format(new Date(form.starts_on + 'T00:00:00Z'))
        : '',
);
</script>

<template>
    <Head :title="title" />

    <div
        class="clover-premium meetup-premium mx-auto box-border w-full max-w-5xl min-w-0 px-4 py-4 sm:px-6 sm:py-6"
    >
        <Link
            data-back-link
            :href="backUrl"
            class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
        >
            ← {{ backLabel(backUrl) }}
        </Link>

        <PhotoHero
            class="mt-3"
            :title="title"
            :subtitle="
                editingId
                    ? 'Conserva las confirmaciones al editar.'
                    : duplicating
                      ? 'Nueva fecha, sin copiar las respuestas.'
                      : 'Elige el día, el plan y los invitados.'
            "
            kicker="Organizar"
            :icon="CalendarHeart"
        />

        <form class="mt-4 space-y-3 sm:space-y-5" @submit.prevent="submit">
            <section
                class="premium-panel space-y-3 rounded-2xl p-3 sm:space-y-4 sm:p-6"
            >
                <h2
                    class="premium-heading flex items-center gap-2 text-lg font-black"
                >
                    <CalendarHeart class="size-5" aria-hidden="true" />
                    ¿Cuándo jugamos?
                </h2>

                <Link
                    v-if="!editingId && !duplicating"
                    href="/availability/create"
                    class="premium-outline flex min-h-14 items-center gap-3 rounded-xl px-3 py-3 text-left"
                    data-availability-create
                >
                    <span
                        class="premium-pill flex size-10 shrink-0 items-center justify-center rounded-xl"
                    >
                        <CalendarSearch class="size-5" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="premium-heading block text-sm font-black">
                            Buscar fecha entre todos
                        </span>
                        <span class="premium-metadata block text-xs">
                            Propón varios días y comparad horarios.
                        </span>
                    </span>
                    <ChevronRight class="size-5 shrink-0" aria-hidden="true" />
                </Link>

                <label class="block text-sm font-semibold">
                    Nombre de la sesión
                    <input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="premium-control mt-1 min-h-11 w-full rounded-xl px-3 py-2"
                    />
                </label>

                <div class="space-y-2">
                    <p class="premium-heading text-sm font-bold">
                        Elegir una fecha
                    </p>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                        <button
                            v-for="option in quickDates"
                            :key="option.value"
                            type="button"
                            :aria-pressed="
                                !otherDayOpen && form.starts_on === option.value
                            "
                            class="meetup-choice flex min-h-14 min-w-0 flex-col items-start justify-center gap-0.5 rounded-xl px-3 py-2 text-left"
                            @click="chooseQuickDate(option.value)"
                        >
                            <span
                                class="premium-heading flex w-full items-center justify-between gap-1 text-sm font-black"
                            >
                                {{ option.label }}

                                <span
                                    v-if="
                                        !otherDayOpen &&
                                        form.starts_on === option.value
                                    "
                                    class="meetup-choice-check flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-black"
                                    aria-hidden="true"
                                >
                                    ✓
                                </span>
                            </span>

                            <span class="premium-metadata text-xs">
                                {{ shortDate(option.value) }}
                            </span>
                        </button>

                        <button
                            type="button"
                            :aria-pressed="otherDayOpen"
                            aria-controls="meetup-other-date"
                            class="meetup-choice flex min-h-14 min-w-0 flex-col items-start justify-center gap-0.5 rounded-xl px-3 py-2 text-left"
                            :class="
                                quickDates.length % 2 === 0
                                    ? 'max-sm:col-span-2'
                                    : ''
                            "
                            @click="chooseOtherDay"
                        >
                            <span
                                class="premium-heading flex w-full items-center justify-between gap-1 text-sm font-black"
                            >
                                <span class="inline-flex items-center gap-1.5">
                                    <CalendarHeart
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Otro día
                                </span>

                                <span
                                    v-if="otherDayOpen"
                                    class="meetup-choice-check flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-black"
                                    aria-hidden="true"
                                >
                                    ✓
                                </span>
                            </span>

                            <span class="premium-metadata text-xs">
                                {{
                                    otherDayOpen &&
                                    !isQuickDate &&
                                    form.starts_on
                                        ? shortDate(form.starts_on)
                                        : 'Elige en el calendario'
                                }}
                            </span>
                        </button>
                    </div>

                    <label
                        v-show="otherDayOpen"
                        id="meetup-other-date"
                        class="block text-sm font-semibold"
                    >
                        Fecha de la sesión

                        <input
                            ref="otherDateInput"
                            v-model="form.starts_on"
                            type="date"
                            :min="today"
                            required
                            class="premium-control mt-1 min-h-11 w-full min-w-0 rounded-xl px-3 py-2"
                        />
                    </label>

                    <div
                        v-if="otherDayOpen && selectedDateLabel"
                        class="premium-metadata flex items-center gap-1.5 text-xs"
                        aria-live="polite"
                    >
                        <CalendarHeart
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />

                        <span class="font-semibold">
                            {{
                                selectedDateLabel.charAt(0).toUpperCase() +
                                selectedDateLabel.slice(1)
                            }}
                        </span>
                    </div>
                </div>
            </section>

            <section
                class="premium-panel space-y-2 rounded-2xl p-3 sm:space-y-3 sm:p-6"
            >
                <h2 class="premium-heading text-lg font-black">El plan</h2>

                <MeetupOptionalSchedule
                    v-model="form.first_game_time"
                    inline
                    type="time"
                    label="Hora aproximada de la primera partida"
                    empty-label="Por concretar"
                    clear-label="Quitar hora de la primera partida"
                    class="premium-pill rounded-xl py-1.5 pr-2 pl-2.5 sm:p-3"
                >
                    <template #heading>
                        <p
                            class="flex min-h-11 items-center gap-1.5 pl-[1.625rem] text-sm font-bold"
                        >
                            <Sun
                                class="size-5 shrink-0 max-sm:hidden"
                                aria-hidden="true"
                            />
                            Primera partida
                        </p>
                    </template>
                </MeetupOptionalSchedule>

                <MeetupOptionalSchedule
                    v-model="form.second_game_time"
                    inline
                    :enabled="form.has_second_game"
                    type="time"
                    label="Hora aproximada de la segunda partida"
                    empty-label="Por concretar"
                    clear-label="Quitar hora de la segunda partida"
                    class="premium-pill rounded-xl py-1.5 pr-2 pl-2.5 sm:p-3"
                >
                    <template #heading>
                        <label
                            class="flex min-h-11 cursor-pointer items-center gap-1.5 text-sm font-bold"
                        >
                            <input
                                v-model="form.has_second_game"
                                :disabled="lockedActivities"
                                type="checkbox"
                                class="meetup-accent size-5 shrink-0"
                            />
                            <Moon
                                class="size-5 shrink-0 max-sm:hidden"
                                aria-hidden="true"
                            />
                            Segunda partida
                        </label>
                    </template>
                </MeetupOptionalSchedule>

                <MeetupOptionalSchedule
                    v-model="form.dinner_time"
                    inline
                    :enabled="form.has_dinner"
                    type="time"
                    label="Hora aproximada de la cena"
                    empty-label="Por concretar"
                    clear-label="Quitar hora de la cena"
                    class="premium-pill rounded-xl py-1.5 pr-2 pl-2.5 sm:p-3"
                >
                    <template #heading>
                        <label
                            class="flex min-h-11 cursor-pointer items-center gap-1.5 text-sm font-bold"
                        >
                            <input
                                v-model="form.has_dinner"
                                :disabled="lockedActivities"
                                type="checkbox"
                                class="meetup-accent size-5 shrink-0"
                            />
                            <Utensils
                                class="size-5 shrink-0 max-sm:hidden"
                                aria-hidden="true"
                            />
                            Cena incluida
                        </label>
                    </template>
                </MeetupOptionalSchedule>

                <p class="premium-metadata text-xs">
                    Puedes dejar las horas sin indicar.
                </p>

                <p
                    v-if="lockedActivities"
                    class="rounded-xl bg-amber-50 p-3 text-xs leading-5 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    Las actividades están protegidas para conservar las
                    confirmaciones. Puedes modificar sus horarios.
                </p>
            </section>

            <section
                class="premium-panel rounded-2xl p-3 sm:p-6"
                aria-labelledby="invitados"
            >
                <h2
                    id="invitados"
                    ref="guestsHeading"
                    tabindex="-1"
                    class="premium-heading flex scroll-mt-20 items-center gap-2 text-lg font-black"
                >
                    <UsersRound class="size-5" aria-hidden="true" />
                    ¿A quién invitamos?
                </h2>

                <p class="premium-metadata mt-1 text-sm">
                    Inclúyete también si quieres registrar tu propia asistencia.
                </p>

                <p
                    v-if="protectedIds.length"
                    class="premium-metadata mt-2 text-xs font-semibold"
                >
                    Los invitados que ya han respondido no pueden retirarse.
                </p>

                <div
                    class="mt-3 flex flex-wrap items-center justify-between gap-2"
                >
                    <span
                        class="premium-ideal rounded-full px-3 py-1.5 text-xs font-bold"
                    >
                        {{ form.player_ids.length }}
                        {{
                            form.player_ids.length === 1
                                ? 'seleccionado'
                                : 'seleccionados'
                        }}
                    </span>
                    <button
                        v-if="playerList.length"
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        @click="toggleAll"
                    >
                        {{
                            form.player_ids.length === playerList.length
                                ? protectedIds.length
                                    ? 'Quitar no confirmados'
                                    : 'Quitar todos'
                                : 'Seleccionar todos'
                        }}
                    </button>
                </div>

                <div
                    class="mt-2 grid grid-cols-2 gap-1.5 sm:grid-cols-3 sm:gap-2"
                >
                    <button
                        v-for="player in playerList"
                        :key="player.id"
                        type="button"
                        :aria-pressed="form.player_ids.includes(player.id)"
                        :disabled="protectedIds.includes(player.id)"
                        :title="
                            protectedIds.includes(player.id)
                                ? 'Ya ha respondido: invitado protegido'
                                : undefined
                        "
                        class="meetup-choice flex min-h-11 min-w-0 items-center gap-1.5 rounded-xl p-2 text-left"
                        @click="togglePlayer(player.id)"
                    >
                        <MeepleIcon
                            :class="[
                                'size-5 shrink-0',
                                playerMeepleColor(player.name, player.color),
                            ]"
                            aria-hidden="true"
                        />
                        <span
                            :class="[
                                'min-w-0 flex-1 text-sm font-bold wrap-anywhere',
                                playerNameColor(player.name, player.color),
                            ]"
                        >
                            {{ player.name }}
                        </span>
                        <span
                            aria-hidden="true"
                            class="meetup-choice-check flex size-4 shrink-0 items-center justify-center rounded-full text-[10px] font-black"
                            :class="
                                form.player_ids.includes(player.id)
                                    ? 'opacity-100'
                                    : 'opacity-0'
                            "
                        >
                            ✓
                        </span>
                    </button>
                </div>

                <p
                    v-if="!playerList.length"
                    class="premium-metadata mt-3 text-sm font-semibold"
                >
                    Todavía no tienes jugadores habituales. Añádelos aquí sin
                    perder lo que has escrito.
                </p>

                <div class="mt-3">
                    <PlayerQuickAddDialog
                        :label="
                            playerList.length
                                ? 'Añadir otro jugador'
                                : 'Añadir jugador'
                        "
                        @created="invitePlayer"
                    />
                </div>
            </section>

            <!--
                Lo que se usa de vez en cuando queda plegado. Se abre solo si
                ya tiene algo distinto de lo normal, si hay un error dentro o
                si se llega desde «Editar confirmaciones».
            -->
            <section
                class="premium-panel rounded-2xl p-3 sm:p-6"
                aria-labelledby="confirmaciones"
            >
                <h2
                    id="confirmaciones"
                    ref="confirmationsHeading"
                    tabindex="-1"
                    class="scroll-mt-20"
                >
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center gap-3 rounded-xl text-left"
                        :aria-expanded="moreOpen"
                        aria-controls="meetup-more-options"
                        @click="moreOpen = !moreOpen"
                    >
                        <SlidersHorizontal
                            class="size-5 shrink-0 text-brand-ink dark:text-highlight-ink"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="premium-heading block text-lg font-black"
                                >Más opciones</span
                            >
                            <span
                                class="premium-metadata block text-xs font-medium"
                                >{{ moreSummary }}</span
                            >
                        </span>
                        <ChevronDown
                            class="size-5 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="moreOpen ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </h2>

                <div
                    v-show="moreOpen"
                    id="meetup-more-options"
                    class="mt-3 space-y-3"
                >
                    <label class="block text-sm font-semibold">
                        Información para tus amigos
                        <textarea
                            v-model="form.description"
                            rows="2"
                            maxlength="2000"
                            placeholder="Lugar, planes, lo que hay que llevar..."
                            class="premium-control mt-1 w-full resize-y rounded-xl px-3 py-2"
                        />
                    </label>

                    <MeetupOptionalSchedule
                        v-model="form.response_deadline_at"
                        type="datetime-local"
                        label="Fecha límite de respuesta (opcional)"
                        empty-label="Sin fecha límite"
                        clear-label="Quitar fecha límite de respuesta"
                    >
                        <template #heading>
                            <p class="text-sm font-semibold">
                                Fecha límite de respuesta (opcional)
                            </p>
                        </template>
                    </MeetupOptionalSchedule>

                    <label
                        class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium"
                    >
                        <input
                            v-model="form.notify_by_email"
                            type="checkbox"
                            class="meetup-accent mt-0.5 size-5 shrink-0"
                        />
                        Avisarme cuando respondan (en el móvil o por correo)
                    </label>

                    <p class="premium-metadata text-xs">
                        Horarios de España peninsular.
                    </p>
                </div>
            </section>

            <div
                v-if="requiresScheduleConfirmation"
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
            >
                <p class="font-bold">Has cambiado la fecha o los horarios</p>
                <p class="mt-2 text-sm leading-6">
                    Ya hay respuestas registradas. Se conservarán, pero deberás
                    avisar a tus amigos para que revisen su asistencia. No se
                    enviará un aviso automático.
                </p>
                <label
                    class="mt-3 flex cursor-pointer items-start gap-3 text-sm font-semibold"
                >
                    <input
                        v-model="form.confirm_schedule_change"
                        type="checkbox"
                        class="meetup-accent mt-0.5 size-5 shrink-0"
                    />
                    Avisaré a los invitados del cambio.
                </label>
            </div>

            <AlertError
                v-if="form.hasErrors || connectionError"
                title="Revisa los datos de la sesión"
                :errors="[
                    ...Object.values(form.errors),
                    ...(connectionError ? [connectionError] : []),
                ]"
            />

            <!-- Fijo solo cuando ya se puede guardar, sin tapar campos pendientes. -->
            <div
                data-meetup-submit
                :class="
                    submitHint
                        ? 'static'
                        : 'sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none'
                "
            >
                <p
                    v-if="submitHint && !form.processing"
                    aria-live="polite"
                    class="premium-metadata mb-2 px-2 text-sm sm:px-0"
                >
                    {{ submitHint }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing || submitHint !== null"
                    class="premium-primary min-h-12 w-full rounded-xl px-5 py-3 font-black disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : editingId
                              ? 'Guardar cambios'
                              : 'Crear sesión'
                    }}
                </button>
            </div>

            <p class="premium-metadata text-center text-sm">
                {{
                    editingId
                        ? 'Se conservarán los enlaces y las respuestas existentes.'
                        : 'La sesión se guardará como borrador.'
                }}
            </p>
        </form>
    </div>

    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
        hide-on-mobile
        hide-near-bottom
        :hide-near-bottom-distance="96"
    />
</template>
