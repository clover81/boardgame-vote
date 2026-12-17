<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CalendarHeart,
    Sun,
    Moon,
    Utensils,
    CheckCircle2,
    MessageSquare,
    Copy,
    Pencil,
    CalendarPlus,
    RefreshCw,
    Hourglass,
    Download,
    ChartNoAxesColumn,
} from '@lucide/vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AlertError from '@/components/AlertError.vue';
import MeetupGameSuggestions from '@/components/MeetupGameSuggestions.vue';
import AccountHomeLink from '@/components/AccountHomeLink.vue';
import { pushDescription } from '@/lib/push-copy';
import GuestAccountCta from '@/components/GuestAccountCta.vue';
import PushOptIn from '@/components/PushOptIn.vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import MeetupJourneyPlays from '@/components/MeetupJourneyPlays.vue';
import type {
    MeetupJourney as Journey,
    MeetupJourneyView,
} from '@/types/meetup-journey';

type Answer = 'yes' | 'no' | 'maybe' | null;
type Activity = 'first_game' | 'second_game' | 'dinner';

interface Guest {
    id: number;
    display_name: string;
    color: string | null;
}

interface OwnResponse extends Guest {
    first_game: Answer;
    second_game: Answer;
    dinner: Answer;
    comment: string | null;
}

const props = defineProps<{
    meetup: {
        name: string;
        starts_on: string;
        first_game_time: string | null;
        has_second_game: boolean;
        second_game_time: string | null;
        has_dinner: boolean;
        dinner_time: string | null;
        description: string | null;
        status: string;
        accepting_responses: boolean;
        response_deadline: string | null;
    };
    responseVersion: string;
    ownResponse: OwnResponse;
    hasResponded: boolean;
    attendanceProgress: {
        responded: number;
        total: number;
        turns: { slot: number; confirmed: number; maybe: number }[];
    } | null;
    suggestionSlots: {
        slot: number;
        game_ids: number[];
        save_url: string | null;
    }[];
    responseUrl: string;
    calendarUrl: string | null;
    googleCalendarUrl: string | null;
    personalLink: string | null;
    journey?: Journey | null;
    journeyView?: MeetupJourneyView | null;
}>();

const viewMode = computed(() => props.journeyView?.mode ?? 'attendance');

const editing = ref(!props.hasResponded);
const editResponseButton = ref<HTMLButtonElement | null>(null);
const questionsHeading = ref<HTMLHeadingElement | null>(null);
const showPersonalLink = ref(false);
const copyMessage = ref('');
const networkError = ref('');
const refreshingProgress = ref(false);
const savingProposals = ref(false);
const loadingProposalCatalog = ref(false);
const proposalsBusy = computed(
    () => savingProposals.value || loadingProposalCatalog.value,
);
const progressMessage = ref('');
const refreshSource = ref<'attendance' | 'suggestions'>('attendance');

const refreshProgress = (source: 'attendance' | 'suggestions') => {
    if (refreshingProgress.value || proposalsBusy.value || form.processing)
        return;

    refreshingProgress.value = true;
    refreshSource.value = source;
    progressMessage.value = '';
    router.reload({
        only: [
            'meetup',
            'ownResponse',
            'responseVersion',
            'hasResponded',
            'attendanceProgress',
            'suggestionSlots',
            'calendarUrl',
            'googleCalendarUrl',
        ],
        onSuccess: () => {
            progressMessage.value = 'Asistencia actualizada.';
        },
        onNetworkError: () => {
            progressMessage.value = 'No se ha podido actualizar la asistencia.';
            return false;
        },
        onFinish: () => {
            refreshingProgress.value = false;
        },
    });
};

const form = useForm({
    response_version: props.responseVersion,
    first_game: props.ownResponse?.first_game ?? (null as Answer),
    second_game: props.ownResponse?.second_game ?? (null as Answer),
    dinner: props.ownResponse?.dinner ?? (null as Answer),
    comment: props.ownResponse?.comment ?? '',
});

const page = usePage();
const flash = computed(
    () =>
        (page.props.flash as
            | { success?: string | null; error?: string | null }
            | undefined) ?? {},
);
const justSaved = computed(
    () => flash.value.success === 'Tu respuesta está guardada.',
);
const pushAfterResponse = computed(
    () => viewMode.value === 'attendance' && props.meetup.accepting_responses,
);

// El aviso de notificaciones va debajo de lo principal: de la respuesta
// guardada mientras se puede confirmar y de «Así fue la partida» al final.
const pushBelowContent = computed(
    () => pushAfterResponse.value || viewMode.value === 'play',
);

const showSavedResponse = computed(
    () =>
        props.hasResponded &&
        (!editing.value || !props.meetup.accepting_responses),
);

const activities = computed(() =>
    [
        {
            key: 'first_game' as Activity,
            label: 'Primera partida',
            icon: Sun,
            time: props.meetup.first_game_time,
            visible: true,
        },
        {
            key: 'second_game' as Activity,
            label: 'Segunda partida',
            icon: Moon,
            time: props.meetup.second_game_time,
            visible: props.meetup.has_second_game,
        },
        {
            key: 'dinner' as Activity,
            label: '¿Te quedas a cenar?',
            icon: Utensils,
            time: props.meetup.dinner_time,
            visible: props.meetup.has_dinner,
        },
    ].filter((activity) => activity.visible),
);

const choices = [
    {
        value: 'yes' as Answer,
        label: 'Sí',
        selectedClass: 'border-brand bg-violet-100 text-violet-900',
    },
    {
        value: 'no' as Answer,
        label: 'No',
        selectedClass: 'border-red-300 bg-red-50 text-red-800',
    },
    {
        value: 'maybe' as Answer,
        label: 'Quizás',
        selectedClass: 'border-amber-400 bg-amber-50 text-amber-900',
    },
];

const answerLabel = (answer: Answer): string => {
    if (answer === null) return 'Pendiente';

    return {
        yes: 'Sí',
        no: 'No',
        maybe: 'Quizás',
    }[answer];
};

const answerClass = (answer: Answer) => {
    if (answer === 'yes') return 'bg-violet-100 text-violet-900';
    if (answer === 'no') return 'bg-red-50 text-red-800';
    if (answer === 'maybe') return 'bg-amber-50 text-amber-900';

    return 'bg-zinc-100 text-zinc-600';
};

const dateLabel = computed(() => {
    const date = new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'full',
        timeZone: 'UTC',
    }).format(new Date(props.meetup.starts_on + 'T12:00:00Z'));
    return date.charAt(0).toLocaleUpperCase('es-ES') + date.slice(1);
});

const timeLabel = (time: string | null) =>
    time ? time.slice(0, 5) + ' h' : 'Hora por concretar';

const answeredCount = computed(
    () =>
        activities.value.filter((activity) => form[activity.key] !== null)
            .length,
);

const ready = computed(
    () =>
        props.meetup.accepting_responses &&
        !form.errors.response_version &&
        activities.value.every((activity) => form[activity.key] !== null),
);

const submit = () => {
    if (
        !ready.value ||
        form.processing ||
        refreshingProgress.value ||
        proposalsBusy.value
    )
        return;

    networkError.value = '';

    form.post(props.responseUrl, {
        preserveState: props.hasResponded ? true : 'errors',
        preserveScroll: 'errors',
        onSuccess: () => {
            editing.value = false;
        },
        onNetworkError: () => {
            networkError.value =
                'No hemos podido confirmar el guardado. Revisa tu conexión y vuelve a intentarlo.';
            return false;
        },
    });
};

const startEditing = async () => {
    form.clearErrors();
    networkError.value = '';
    form.defaults({
        response_version: props.responseVersion,
        first_game: props.ownResponse.first_game,
        second_game: props.ownResponse.second_game,
        dinner: props.ownResponse.dinner,
        comment: props.ownResponse.comment ?? '',
    });
    form.reset();
    editing.value = true;
    await nextTick();
    questionsHeading.value?.focus();
};

const cancelEditing = async () => {
    if (form.processing) return;
    form.reset();
    form.clearErrors();
    networkError.value = '';
    editing.value = false;
    await nextTick();
    editResponseButton.value?.focus();
};

const copyPersonalLink = async () => {
    if (!props.personalLink) return;

    try {
        await navigator.clipboard.writeText(props.personalLink);
        copyMessage.value = 'Enlace personal copiado.';
    } catch {
        showPersonalLink.value = true;
        copyMessage.value = 'Copia manualmente el enlace.';
    }
};
</script>

<template>
    <Head title="Quedadas · Clover" />

    <main class="clover-vote-premium meetup-public min-h-screen text-zinc-900">
        <div
            class="mx-auto box-border w-full max-w-2xl min-w-0 px-3 pt-3 pb-16 sm:px-6 sm:pt-6"
        >
            <AccountHomeLink :url="journey?.account_home_url" />

            <header
                class="relative isolate overflow-hidden rounded-3xl bg-[#302047] text-white shadow-lg"
            >
                <img
                    src="/images/catalog-shelf-comic.webp"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 h-full w-full object-cover object-[center_40%] brightness-110 saturate-[1.15]"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-hero-deep/95 via-hero-mid/45 to-hero-deep/10 sm:from-hero-mid/75 sm:via-hero-mid/10 sm:to-transparent"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-r from-hero-deep/65 via-hero-mid/15 to-transparent sm:from-hero-deep/90 sm:via-hero-mid/35 sm:to-hero-deep/5"
                />

                <div class="p-4 sm:p-7">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11"
                        >
                            <CalendarHeart class="size-6" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="font-bold">Quedadas · Clover</p>
                            <p class="text-xs text-violet-100">
                                Invitación personal
                            </p>
                        </div>
                    </div>

                    <p
                        class="mt-4 text-lg font-bold wrap-anywhere text-highlight-ink"
                    >
                        ¡Hola, {{ ownResponse.display_name }}!
                    </p>

                    <h1
                        class="mt-1 text-2xl font-black tracking-tight wrap-anywhere sm:text-4xl"
                    >
                        {{ meetup.name }}
                    </h1>

                    <p
                        class="mt-2 text-sm font-semibold text-violet-100 sm:text-base"
                    >
                        {{ dateLabel }}
                    </p>
                </div>
            </header>

            <!-- Mientras se puede confirmar, el aviso de notificaciones va
                 debajo de la respuesta guardada: primero, apuntarse. -->
            <MeetupJourney
                v-if="journey"
                :journey="journey"
                :hide-push="pushBelowContent"
                class="mt-3"
            />

            <!-- Fase en espera: el organizador aún no ha desbloqueado este paso -->
            <section
                v-if="viewMode === 'waiting' && journeyView?.waiting"
                role="status"
                class="vote-premium-panel mt-4 rounded-2xl border bg-white p-6 text-center"
            >
                <span
                    class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-violet-50 text-brand-ink"
                    aria-hidden="true"
                >
                    <Hourglass class="size-7" />
                </span>
                <h2 class="mt-3 text-lg font-black">
                    {{ journeyView.waiting.title }}
                </h2>
                <p
                    class="mx-auto mt-2 max-w-md text-sm leading-6 text-zinc-600"
                >
                    {{ journeyView.waiting.text }}
                </p>
                <p class="mt-3 text-xs font-semibold text-zinc-500">
                    No hace falta que recargues: te avisaremos aquí.
                </p>
            </section>

            <template v-else-if="viewMode === 'play' && journeyView">
                <MeetupJourneyPlays :plays="journeyView.plays" />
                <!-- Primero la partida; las propuestas, al final. -->
                <PushOptIn
                    v-if="journey?.push"
                    :public-key="journey.push.public_key"
                    :url="journey.push.url"
                    :description="pushDescription('play')"
                />
                <GuestAccountCta
                    v-if="journey?.account_url"
                    :url="journey.account_url"
                />
                <a
                    v-if="journey?.statistics_url"
                    :href="journey.statistics_url"
                    class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 px-4 text-sm font-bold text-brand-ink"
                >
                    <ChartNoAxesColumn class="size-4" aria-hidden="true" />
                    Ver mis estadísticas
                </a>
            </template>

            <template v-if="viewMode === 'attendance'">
                <section
                    v-if="
                        meetup.status !== 'cancelled' &&
                        !showSavedResponse &&
                        !meetup.accepting_responses
                    "
                    aria-label="Horario previsto"
                    class="vote-premium-panel mt-3 grid gap-2 rounded-2xl border bg-white p-3"
                    :class="
                        activities.length === 1
                            ? 'sm:grid-cols-1'
                            : activities.length === 2
                              ? 'sm:grid-cols-2'
                              : 'sm:grid-cols-3'
                    "
                >
                    <div
                        v-for="activity in activities"
                        :key="activity.key"
                        class="flex min-w-0 items-center gap-2 rounded-xl bg-[#faf8fc] p-2.5"
                    >
                        <component
                            :is="activity.icon"
                            class="size-5 shrink-0 text-brand-ink"
                            aria-hidden="true"
                        />
                        <div class="min-w-0">
                            <p class="text-xs font-bold">
                                {{
                                    activity.key === 'dinner'
                                        ? 'Cena'
                                        : activity.label
                                }}
                            </p>
                            <p class="text-sm font-semibold text-zinc-700">
                                {{ timeLabel(activity.time) }}
                            </p>
                        </div>
                    </div>
                </section>

                <div
                    v-if="meetup.status === 'cancelled'"
                    role="status"
                    class="mt-4 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-900"
                >
                    <h2 class="text-lg font-black">Quedada cancelada</h2>
                    <p class="mt-2 text-sm leading-6">
                        El organizador ha cancelado esta reunión. Ya no se
                        admiten nuevas respuestas.
                    </p>
                </div>

                <section
                    v-if="meetup.description"
                    class="vote-premium-panel mt-3 rounded-2xl border bg-white p-3 sm:p-4"
                >
                    <p
                        v-if="meetup.description"
                        class="text-sm leading-6 wrap-anywhere whitespace-pre-line"
                    >
                        {{ meetup.description }}
                    </p>
                </section>

                <p
                    v-if="flash.error"
                    role="alert"
                    class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-900"
                >
                    {{ flash.error }}
                </p>

                <section
                    v-if="showSavedResponse"
                    class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
                >
                    <div class="text-center">
                        <span
                            class="mx-auto flex size-12 items-center justify-center rounded-full bg-violet-100 text-brand-ink"
                            :class="{ 'meetup-saved-pop': justSaved }"
                        >
                            <CheckCircle2 class="size-7" aria-hidden="true" />
                        </span>
                        <h2 class="mt-2 text-xl font-black" role="status">
                            {{
                                justSaved
                                    ? '¡Respuesta guardada!'
                                    : 'Tu respuesta'
                            }}
                        </h2>
                    </div>

                    <div class="mt-3 space-y-2">
                        <div
                            v-for="activity in activities"
                            :key="activity.key"
                            class="flex items-center gap-2 rounded-xl border border-violet-100 bg-[#faf8fc] p-2.5"
                        >
                            <component
                                :is="activity.icon"
                                class="size-5 shrink-0 text-brand-ink"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold">
                                    {{ activity.label }}
                                </p>
                                <p class="text-xs text-zinc-600">
                                    {{ timeLabel(activity.time) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-3 py-1 text-xs font-bold"
                                :class="answerClass(ownResponse[activity.key])"
                            >
                                {{ answerLabel(ownResponse[activity.key]) }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="ownResponse.comment"
                        class="mt-4 rounded-xl bg-violet-50 p-3 text-sm wrap-anywhere whitespace-pre-line text-violet-900"
                    >
                        {{ ownResponse.comment }}
                    </p>

                    <button
                        v-if="meetup.accepting_responses"
                        ref="editResponseButton"
                        type="button"
                        class="vote-premium-primary mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 font-bold text-white"
                        @click="startEditing"
                    >
                        <Pencil class="size-4" aria-hidden="true" />
                        Modificar mi respuesta
                    </button>

                    <p
                        v-else
                        class="mt-3 rounded-xl bg-zinc-100 p-3 text-center text-sm font-medium"
                    >
                        {{
                            meetup.status === 'cancelled'
                                ? 'La quedada está cancelada.'
                                : 'Las confirmaciones están cerradas.'
                        }}
                    </p>

                    <p
                        v-if="
                            meetup.response_deadline &&
                            meetup.accepting_responses
                        "
                        class="mt-2 text-center text-xs text-zinc-600"
                    >
                        Puedes modificar tu respuesta hasta el
                        {{ meetup.response_deadline }} h.
                    </p>

                    <PushOptIn
                        v-if="journey?.push && pushAfterResponse"
                        :public-key="journey.push.public_key"
                        :url="journey.push.url"
                        :description="pushDescription('attendance')"
                    />
                </section>

                <form
                    v-else-if="meetup.accepting_responses"
                    class="vote-premium-panel mt-3 space-y-3 rounded-2xl border bg-white p-3 sm:p-5"
                    @submit.prevent="submit"
                >
                    <section aria-labelledby="meetup-questions">
                        <h2
                            id="meetup-questions"
                            ref="questionsHeading"
                            tabindex="-1"
                            class="text-xl font-black"
                        >
                            {{
                                hasResponded
                                    ? 'Modifica tu asistencia'
                                    : '¿Te apuntas?'
                            }}
                        </h2>
                        <p class="mt-1 text-sm text-zinc-600">
                            Cuéntanos a qué partes del plan puedes venir.
                        </p>
                        <p
                            v-if="meetup.response_deadline"
                            class="mt-2 text-xs font-medium text-zinc-700"
                        >
                            {{
                                hasResponded
                                    ? 'Puedes modificar tu respuesta hasta el'
                                    : 'Confirma antes del'
                            }}
                            {{ meetup.response_deadline }} h.
                        </p>

                        <p
                            class="mt-3 text-xs font-semibold text-zinc-600"
                            role="status"
                        >
                            {{ answeredCount }} de
                            {{ activities.length }} opciones respondidas
                        </p>
                        <div
                            class="mt-2 h-2 overflow-hidden rounded-full bg-violet-100"
                            aria-hidden="true"
                        >
                            <div
                                class="h-full rounded-full bg-brand"
                                :style="{
                                    width: `${(answeredCount / activities.length) * 100}%`,
                                }"
                            />
                        </div>

                        <fieldset
                            v-for="activity in activities"
                            :key="activity.key"
                            :disabled="form.processing"
                            class="mt-3 min-w-0 rounded-xl border border-violet-100 bg-[#faf8fc] p-2.5 disabled:opacity-70 sm:p-3"
                        >
                            <legend class="sr-only">
                                {{ activity.label }}
                            </legend>

                            <div class="flex items-center gap-3">
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-brand-ink sm:size-10"
                                >
                                    <component
                                        :is="activity.icon"
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div>
                                    <p class="font-bold">
                                        {{ activity.label }}
                                    </p>
                                    <p class="text-xs text-zinc-600">
                                        {{ timeLabel(activity.time) }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-2 grid grid-cols-3 gap-1.5 sm:gap-2">
                                <label
                                    v-for="choice in choices"
                                    :key="choice.label"
                                    class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-1 rounded-xl border-2 px-1 py-2 text-sm font-bold focus-within:ring-2 focus-within:ring-violet-500 motion-safe:transition-colors"
                                    :class="
                                        form[activity.key] === choice.value
                                            ? choice.selectedClass
                                            : 'border-zinc-200 bg-white text-zinc-700'
                                    "
                                >
                                    <input
                                        v-model="form[activity.key]"
                                        :name="activity.key"
                                        type="radio"
                                        :value="choice.value"
                                        class="sr-only"
                                    />
                                    <span
                                        v-if="
                                            form[activity.key] === choice.value
                                        "
                                        class="shrink-0"
                                        aria-hidden="true"
                                        >✓</span
                                    >
                                    {{ choice.label }}
                                </label>
                            </div>
                        </fieldset>
                    </section>

                    <section class="border-t border-violet-100 pt-3">
                        <label
                            class="flex items-center gap-2 text-sm font-bold"
                            for="meetup-comment"
                        >
                            <MessageSquare
                                class="size-5 text-brand-ink"
                                aria-hidden="true"
                            />
                            ¿Algo que quieras comentar?
                        </label>

                        <textarea
                            id="meetup-comment"
                            v-model="form.comment"
                            :disabled="form.processing"
                            rows="2"
                            maxlength="1000"
                            placeholder="Llegaré más tarde, llevo algo para cenar..."
                            class="mt-2 w-full resize-y rounded-xl border border-violet-200 bg-white px-3 py-2 text-base text-zinc-900"
                        />

                        <p class="mt-1 text-xs text-zinc-600">
                            Opcional. Solo tú y el organizador podréis leerlo.
                        </p>
                    </section>

                    <AlertError
                        v-if="form.hasErrors || networkError"
                        title="Revisa tu respuesta"
                        :errors="[
                            ...Object.values(form.errors),
                            ...(networkError ? [networkError] : []),
                        ]"
                    />

                    <button
                        v-if="form.errors.response_version"
                        type="button"
                        class="min-h-11 w-full rounded-xl border border-violet-200 bg-white px-4 font-bold text-brand-ink"
                        @click="startEditing"
                    >
                        Descartar mi edición y cargar los datos actuales
                    </button>

                    <button
                        type="submit"
                        :disabled="
                            !ready ||
                            form.processing ||
                            refreshingProgress ||
                            proposalsBusy
                        "
                        class="vote-premium-primary flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 font-black text-white disabled:bg-zinc-300 disabled:text-zinc-700"
                    >
                        <CheckCircle2 class="size-5" aria-hidden="true" />
                        {{
                            form.processing
                                ? 'Guardando...'
                                : hasResponded
                                  ? 'Guardar cambios'
                                  : 'Confirmar mi asistencia'
                        }}
                    </button>

                    <button
                        v-if="hasResponded"
                        type="button"
                        :disabled="form.processing"
                        class="min-h-11 w-full rounded-xl border border-violet-200 bg-white px-4 font-bold text-brand-ink disabled:opacity-50"
                        @click="cancelEditing"
                    >
                        Cancelar cambios
                    </button>

                    <p class="text-center text-xs text-zinc-600">
                        <span v-if="!ready"
                            >Responde a todas las opciones para continuar.
                        </span>
                        Tu enlace es personal. Puedes modificar tus planes
                        mientras las confirmaciones estén abiertas.
                    </p>
                </form>

                <section
                    v-else-if="meetup.status !== 'cancelled'"
                    class="vote-premium-panel mt-4 rounded-2xl border bg-white p-6 text-center"
                >
                    <h2 class="text-xl font-black">Confirmaciones cerradas</h2>
                    <p class="mt-2 text-sm text-zinc-600">
                        Ya no se admiten nuevas respuestas.
                    </p>
                </section>

                <div
                    v-if="googleCalendarUrl && calendarUrl"
                    class="mt-3 grid grid-cols-2 gap-2"
                >
                    <a
                        :href="googleCalendarUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="vote-premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
                    >
                        <CalendarPlus
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="sm:hidden">Google Calendar</span
                        ><span class="max-sm:hidden"
                            >Añadir a Google Calendar</span
                        >
                    </a>
                    <a
                        :href="calendarUrl"
                        class="vote-premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl border border-brand/20 bg-white px-2 py-2.5 text-center text-sm leading-tight font-bold text-brand-ink"
                    >
                        <Download class="size-5 shrink-0" aria-hidden="true" />
                        <span class="sm:hidden">Otros calendarios</span
                        ><span class="max-sm:hidden"
                            >Descargar para otros calendarios</span
                        >
                    </a>
                </div>

                <section
                    v-if="attendanceProgress"
                    class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
                    aria-labelledby="meetup-attendance-progress"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2
                            id="meetup-attendance-progress"
                            class="min-w-0 text-lg font-black"
                        >
                            Asistencia del grupo
                        </h2>
                        <button
                            type="button"
                            class="vote-premium-outline inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 text-sm font-bold text-brand-ink disabled:opacity-60"
                            :disabled="
                                refreshingProgress ||
                                proposalsBusy ||
                                form.processing
                            "
                            @click="refreshProgress('attendance')"
                        >
                            <RefreshCw
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                refreshingProgress
                                    ? 'Actualizando…'
                                    : 'Actualizar'
                            }}
                        </button>
                    </div>
                    <p class="text-sm font-semibold text-zinc-700 tabular-nums">
                        {{
                            attendanceProgress.responded === 1
                                ? 'Ha respondido'
                                : 'Han respondido'
                        }}
                        {{ attendanceProgress.responded }} de
                        {{ attendanceProgress.total }}
                    </p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <div
                            v-for="turn in attendanceProgress.turns"
                            :key="turn.slot"
                            class="min-w-0 rounded-xl bg-violet-50 p-3 text-violet-950"
                        >
                            <p class="text-sm font-bold">
                                {{
                                    turn.slot === 1
                                        ? 'Primera partida'
                                        : 'Segunda partida'
                                }}
                            </p>
                            <p
                                v-if="turn.maybe"
                                class="mt-1 text-lg font-black tabular-nums"
                            >
                                {{
                                    turn.confirmed
                                        ? `${turn.confirmed}–${turn.confirmed + turn.maybe}`
                                        : `Hasta ${turn.maybe}`
                                }}
                                jugadores posibles
                            </p>
                            <p
                                class="mt-1 flex flex-wrap gap-x-2 gap-y-1 text-sm tabular-nums"
                            >
                                <span class="whitespace-nowrap"
                                    >{{ turn.confirmed }}
                                    {{
                                        turn.confirmed === 1
                                            ? 'confirmado'
                                            : 'confirmados'
                                    }}</span
                                >
                                <span
                                    v-if="turn.maybe"
                                    class="whitespace-nowrap"
                                    >{{ turn.maybe }} quizás</span
                                >
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="progressMessage && refreshSource === 'attendance'"
                        class="mt-2 text-xs text-zinc-600"
                        role="status"
                    >
                        {{ progressMessage }}
                    </p>
                </section>

                <MeetupGameSuggestions
                    v-if="attendanceProgress && suggestionSlots.length"
                    v-model:saving="savingProposals"
                    v-model:loading="loadingProposalCatalog"
                    :attendance-busy="refreshingProgress || form.processing"
                    :slots="suggestionSlots"
                    :turns="attendanceProgress.turns"
                    :guest-count="attendanceProgress.total"
                >
                    <template #refresh>
                        <button
                            type="button"
                            class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 text-sm font-bold text-brand-ink disabled:opacity-60"
                            :disabled="
                                refreshingProgress ||
                                proposalsBusy ||
                                form.processing
                            "
                            @click="refreshProgress('suggestions')"
                        >
                            <RefreshCw
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                refreshingProgress
                                    ? 'Actualizando…'
                                    : 'Actualizar'
                            }}
                        </button>
                        <p
                            v-if="
                                progressMessage &&
                                refreshSource === 'suggestions'
                            "
                            class="basis-full text-xs text-zinc-600"
                            role="status"
                        >
                            {{ progressMessage }}
                        </p>
                    </template>
                </MeetupGameSuggestions>

                <details
                    v-if="
                        personalLink &&
                        showSavedResponse &&
                        !journey?.account_home_url
                    "
                    class="vote-premium-panel mt-3 rounded-xl border bg-white p-3"
                >
                    <summary
                        class="min-h-11 cursor-pointer py-3 text-sm font-bold text-brand-ink"
                    >
                        Guardar o recuperar mi enlace personal
                    </summary>
                    <p class="mt-1 text-xs leading-5 text-zinc-600">
                        Te permitirá recuperar tu respuesta desde otro
                        dispositivo. No lo compartas con otras personas.
                    </p>

                    <button
                        type="button"
                        class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 px-3 text-sm font-bold text-brand-ink"
                        @click="copyPersonalLink"
                    >
                        <Copy class="size-4" aria-hidden="true" />
                        Copiar enlace personal
                    </button>

                    <button
                        type="button"
                        class="mt-2 min-h-11 w-full text-sm font-bold text-violet-700 underline"
                        @click="showPersonalLink = !showPersonalLink"
                    >
                        {{
                            showPersonalLink
                                ? 'Ocultar enlace'
                                : 'Mostrar enlace'
                        }}
                    </button>

                    <input
                        v-if="showPersonalLink"
                        :value="personalLink"
                        readonly
                        aria-label="Enlace personal de recuperación"
                        class="mt-2 min-h-11 w-full min-w-0 rounded-lg border border-zinc-300 px-3 py-2 text-base"
                        @focus="($event.target as HTMLInputElement).select()"
                    />

                    <p role="status" class="mt-1 text-xs text-zinc-600">
                        {{ copyMessage }}
                    </p>
                </details>
            </template>

            <footer
                class="mt-6 text-center text-xs font-semibold text-zinc-500"
            >
                Clover · Buenos juegos, mejor compañía.
            </footer>
        </div>

        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-near-bottom
            :hide-near-bottom-distance="96"
        />
    </main>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .meetup-saved-pop {
        animation: meetup-saved-pop 420ms ease-out both;
    }
}

@keyframes meetup-saved-pop {
    0% {
        transform: scale(0.82);
        opacity: 0.6;
    }
    65% {
        transform: scale(1.08);
        opacity: 1;
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>
