<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import {
    CalendarHeart, Sun, Moon, Utensils,
    CheckCircle2, MessageSquare, Copy, Pencil, KeyRound, CalendarPlus,
} from '@lucide/vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AlertError from '@/components/AlertError.vue';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';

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
    guests: Guest[];
    accessRevoked: boolean;
    ownResponse: OwnResponse | null;
    responseUrl: string;
    calendarUrl: string | null;
    recoverUrl: string;
    personalLink: string | null;
}>();

const editing = ref(!props.ownResponse);
const showPersonalLink = ref(false);
const copyMessage = ref('');
const networkError = ref('');

const form = useForm({
    invitation_id: props.ownResponse?.id ?? (null as number | null),
    first_game: props.ownResponse?.first_game ?? (null as Answer),
    second_game: props.ownResponse?.second_game ?? (null as Answer),
    dinner: props.ownResponse?.dinner ?? (null as Answer),
    comment: props.ownResponse?.comment ?? '',
});

const recovery = useForm({ credential: '' });
const recoveryConnectionError = ref('');

onMounted(() => {
    const hash = new URLSearchParams(window.location.hash.slice(1));
    const credential = hash.get('respuesta');

    if (credential && /^[a-f0-9]{64}$/.test(credential)) {
        recovery.credential = credential;

        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname + window.location.search
        );
    }
});

const recover = () => {
    if (recovery.processing) return;

    recoveryConnectionError.value = '';

    recovery.post(props.recoverUrl, {
        preserveState: 'errors',
        onNetworkError: () => {
            recoveryConnectionError.value =
                'No hemos podido recuperar tu respuesta. Revisa tu conexión y vuelve a intentarlo.';
            return false;
        },
    });
};

const cancelRecovery = () => {
    if (recovery.processing) return;

    recovery.reset();
    recovery.clearErrors();
    recoveryConnectionError.value = '';
};

const selectedGuest = computed(() =>
    props.ownResponse
    ?? props.guests.find(guest => guest.id === form.invitation_id)
    ?? null
);

const activities = computed(() => [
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
].filter(activity => activity.visible));

const choices = [
    {
        value: 'yes' as Answer,
        label: 'Sí',
        selectedClass: 'border-lime-500 bg-[#e6f99a] text-[#25310e]',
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
    if (answer === 'yes') return 'bg-[#e6f99a] text-[#25310e]';
    if (answer === 'no') return 'bg-red-50 text-red-800';
    if (answer === 'maybe') return 'bg-amber-50 text-amber-900';

    return 'bg-zinc-100 text-zinc-600';
};

const dateLabel = computed(() =>
    new Intl.DateTimeFormat('es-ES', { dateStyle: 'full' })
        .format(new Date(props.meetup.starts_on + 'T12:00:00'))
);

const timeLabel = (time: string | null) =>
    time ? time.slice(0, 5) + ' h' : 'Hora por concretar';

const answeredCount = computed(() =>
    activities.value.filter(activity => form[activity.key] !== null).length
);

const ready = computed(() =>
    props.meetup.accepting_responses
    && !props.accessRevoked
    && form.invitation_id !== null
    && activities.value.every(activity => form[activity.key] !== null)
);

const publicNameColor = (guest: Guest) =>
    playerNameColor(guest.display_name, guest.color)
        .split(/\s+/)
        .filter(value => !value.startsWith('dark:'))
        .join(' ');

const submit = () => {
    if (!ready.value || form.processing) return;

    networkError.value = '';

    form.post(props.responseUrl, {
        preserveState: 'errors',
        preserveScroll: 'errors',
        onNetworkError: () => {
            networkError.value =
                'No hemos podido confirmar el guardado. Revisa tu conexión y vuelve a intentarlo.';
            return false;
        },
    });
};

const cancelEditing = () => {
    form.reset();
    form.clearErrors();
    networkError.value = '';
    editing.value = false;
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
    <Head title="Partidas · Clover" />

    <main class="clover-vote-premium meetup-public min-h-screen text-zinc-900">
        <div class="mx-auto box-border w-full min-w-0 max-w-2xl px-3 pt-3 pb-16 sm:px-6 sm:pt-6">
            <header class="relative isolate overflow-hidden rounded-3xl bg-[#302047] text-white shadow-lg">
                <img
                    src="/images/catalog-shelf-comic.webp"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 h-full w-full object-cover object-[center_40%] brightness-110 saturate-[1.15]"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-[#170927]/95 via-[#210d3b]/45 to-[#170927]/10 sm:from-[#24083e]/75 sm:via-[#210d3b]/10 sm:to-transparent"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-r from-[#170927]/65 via-[#250940]/15 to-transparent sm:from-[#170927]/90 sm:via-[#250940]/35 sm:to-[#19072b]/5"
                />

                <div class="p-5 sm:p-8">
                    <div class="flex items-center gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#CCFF00] text-[#5200FF]">
                            <CalendarHeart class="size-6" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="font-bold">Juegos de mesa</p>
                            <p class="text-sm text-violet-100">Partidas · Clover</p>
                        </div>
                    </div>

                    <p class="mt-6 text-sm font-bold text-[#CCFF00]">
                        ¿Te apuntas a la partida?
                    </p>

                    <h1 class="mt-2 wrap-anywhere text-3xl font-black tracking-tight sm:text-4xl">
                        {{ meetup.name }}
                    </h1>

                    <p class="mt-3 font-semibold capitalize text-violet-100">
                        {{ dateLabel }}
                    </p>
                </div>
            </header>

            <section
                v-if="meetup.status !== 'cancelled'"
                aria-label="Horario previsto"
                class="vote-premium-panel mt-3 grid gap-2 rounded-2xl border bg-white p-3"
                :class="activities.length === 1 ? 'sm:grid-cols-1' : activities.length === 2 ? 'sm:grid-cols-2' : 'sm:grid-cols-3'"
            >
                <div v-for="activity in activities" :key="activity.key" class="flex min-w-0 items-center gap-2 rounded-xl bg-[#faf8fc] p-2.5">
                    <component :is="activity.icon" class="size-5 shrink-0 text-[#5200FF]" aria-hidden="true" />
                    <div class="min-w-0">
                        <p class="text-xs font-bold">{{ activity.key === 'dinner' ? 'Cena' : activity.label }}</p>
                        <p class="text-sm font-semibold text-zinc-700">{{ timeLabel(activity.time) }}</p>
                    </div>
                </div>
            </section>

            <a
                v-if="calendarUrl"
                :href="calendarUrl"
                class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-2.5 text-sm font-bold text-[#5200FF]"
            >
                <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                Añadir al calendario
            </a>


            <div
                v-if="meetup.status === 'cancelled'"
                role="status"
                class="mt-4 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-900"
            >
                <h2 class="text-lg font-black">Partida cancelada</h2>
                <p class="mt-2 text-sm leading-6">
                    El organizador ha cancelado esta reunión.
                    Ya no se admiten nuevas respuestas.
                </p>
            </div>

            <section
                v-if="meetup.description || (meetup.response_deadline && meetup.accepting_responses)"
                class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4"
            >
                <p v-if="meetup.description" class="whitespace-pre-line wrap-anywhere text-sm leading-6">
                    {{ meetup.description }}
                </p>
                <p v-if="meetup.response_deadline && meetup.accepting_responses" class="mt-2 text-xs font-medium text-zinc-600">
                    Confirma antes del {{ meetup.response_deadline }}
                </p>
            </section>

            <section
                v-if="recovery.credential"
                class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4"
            >
                <h2 class="flex items-center gap-2 font-black">
                    <KeyRound class="size-5 text-[#5200FF]" aria-hidden="true" />
                    Recuperar mi respuesta
                </h2>
                <p class="mt-2 text-sm text-zinc-600">
                    Has abierto tu enlace personal. Pulsa para recuperar tu confirmación.
                </p>
                <p v-if="recovery.errors.credential" role="alert" class="mt-2 text-sm text-red-700">
                    {{ recovery.errors.credential }}
                </p>
                <button
                    type="button"
                    :disabled="recovery.processing"
                    class="vote-premium-primary mt-3 min-h-12 w-full rounded-xl bg-[#5200FF] px-4 py-3 font-bold text-white disabled:opacity-50"
                    @click="recover"
                >
                    {{ recovery.processing ? 'Recuperando...' : 'Recuperar respuesta' }}
                </button>

                <p
                    v-if="recoveryConnectionError"
                    role="alert"
                    class="mt-3 text-sm text-red-700"
                >
                    {{ recoveryConnectionError }}
                </p>

                <button
                    type="button"
                    :disabled="recovery.processing"
                    class="vote-premium-outline mt-2 min-h-11 w-full rounded-xl border border-violet-200 px-3 text-sm font-bold text-[#5200FF]"
                    @click="cancelRecovery"
                >
                    Volver a la invitación
                </button>
            </section>

            <section
                v-else-if="accessRevoked"
                class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
            >
                <h2 class="flex items-center gap-2 text-lg font-black">
                    <KeyRound class="size-5 shrink-0 text-[#5200FF]" aria-hidden="true" />
                    Tu acceso personal ha cambiado
                </h2>
                <p class="mt-2 text-sm leading-6 text-zinc-600">
                    Utiliza el nuevo enlace personal que te facilite el organizador.
                    Desde esta sesión ya no se pueden registrar nuevas respuestas.
                </p>
            </section>

            <section
                v-else-if="ownResponse && (!editing || !meetup.accepting_responses)"
                class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
            >
                <div class="text-center">
                    <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-[#e6f99a] text-[#5200FF]">
                        <CheckCircle2 class="size-9" aria-hidden="true" />
                    </span>
                    <h2 class="mt-4 text-2xl font-black">¡Respuesta guardada!</h2>
                    <p class="mt-2 text-sm text-zinc-600">
                        Gracias, <span class="wrap-anywhere">{{ ownResponse.display_name }}</span>.
                    </p>
                </div>

                <div class="mt-5 space-y-2">
                    <div
                        v-for="activity in activities"
                        :key="activity.key"
                        class="flex items-center gap-3 rounded-xl border border-violet-100 bg-[#faf8fc] p-3"
                    >
                        <component :is="activity.icon" class="size-5 shrink-0 text-[#5200FF]" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold">{{ activity.label }}</p>
                            <p class="text-xs text-zinc-600">{{ timeLabel(activity.time) }}</p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-3 py-1 text-xs font-bold"
                            :class="answerClass(ownResponse[activity.key])"
                        >
                            {{ answerLabel(ownResponse[activity.key]) }}
                        </span>
                    </div>
                </div>

                <p v-if="ownResponse.comment" class="mt-4 whitespace-pre-line wrap-anywhere rounded-xl bg-violet-50 p-3 text-sm text-violet-900">
                    {{ ownResponse.comment }}
                </p>

                <button
                    v-if="meetup.accepting_responses"
                    type="button"
                    class="vote-premium-primary mt-5 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#5200FF] px-4 py-3 font-bold text-white"
                    @click="editing = true"
                >
                    <Pencil class="size-4" aria-hidden="true" />
                    Modificar mi respuesta
                </button>

                <p v-else class="mt-4 rounded-xl bg-zinc-100 p-3 text-center text-sm font-medium">
                    {{ meetup.status === 'cancelled' ? 'La partida está cancelada.' : 'Las confirmaciones están cerradas.' }}
                </p>

                <div v-if="personalLink" class="mt-4 rounded-xl border border-violet-100 p-3">
                    <p class="text-sm font-bold">Guarda tu enlace personal</p>
                    <p class="mt-1 text-xs leading-5 text-zinc-600">
                        Te permitirá recuperar tu respuesta desde otro dispositivo.
                        No lo compartas con otras personas.
                    </p>

                    <button
                        type="button"
                        class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 px-3 text-sm font-bold text-[#5200FF]"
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
                        {{ showPersonalLink ? 'Ocultar enlace' : 'Mostrar enlace' }}
                    </button>

                    <input
                        v-if="showPersonalLink"
                        :value="personalLink"
                        readonly
                        aria-label="Enlace personal de recuperación"
                        class="mt-2 w-full min-w-0 rounded-lg border border-zinc-300 px-3 py-2 text-sm"
                    />

                    <p role="status" class="mt-1 text-xs text-zinc-600">
                        {{ copyMessage }}
                    </p>
                </div>
            </section>

            <form
                v-else-if="meetup.accepting_responses"
                class="mt-4 space-y-4"
                @submit.prevent="submit"
            >
                <section class="vote-premium-panel rounded-2xl border bg-white p-4">
                    <h2 class="text-lg font-black">¿Quién eres?</h2>

                    <select
                        v-if="!ownResponse"
                        v-model="form.invitation_id"
                        aria-label="Selecciona tu nombre"
                        class="mt-3 min-h-12 w-full min-w-0 rounded-xl border border-violet-200 bg-white px-3 font-semibold text-zinc-900"
                    >
                        <option :value="null" disabled>Elige tu nombre</option>
                        <option v-for="guest in guests" :key="guest.id" :value="guest.id">
                            {{ guest.display_name }}
                        </option>
                    </select>

                    <div
                        v-if="selectedGuest"
                        class="mt-3 flex min-w-0 items-center gap-2 font-bold"
                        :class="publicNameColor(selectedGuest)"
                    >
                        <MeepleIcon
                            :class="['size-7 shrink-0', playerMeepleColor(selectedGuest.display_name, selectedGuest.color)]"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 wrap-anywhere">{{ selectedGuest.display_name }}</span>
                    </div>

                    <p class="mt-2 text-xs text-zinc-600">
                        Si ya has respondido desde otro dispositivo, utiliza tu enlace personal.
                    </p>
                </section>

                <section class="vote-premium-panel rounded-2xl border bg-white p-4 sm:p-6">
                    <h2 class="text-xl font-black">¿Te apuntas?</h2>
                    <p class="mt-1 text-sm text-zinc-600">
                        Cuéntanos a qué partes del plan puedes venir.
                    </p>

                    <p class="mt-3 text-xs font-semibold text-zinc-600" role="status">
                        {{ answeredCount }} de {{ activities.length }} opciones respondidas
                    </p>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-violet-100" aria-hidden="true">
                        <div class="h-full rounded-full bg-[#7040d0]" :style="{ width: `${answeredCount / activities.length * 100}%` }" />
                    </div>

                    <fieldset
                        v-for="activity in activities"
                        :key="activity.key"
                        class="mt-4 min-w-0 rounded-xl border border-violet-100 bg-[#faf8fc] p-3"
                    >
                        <legend class="sr-only">{{ activity.label }}</legend>

                        <div class="flex items-center gap-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-[#5200FF]">
                                <component :is="activity.icon" class="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="font-bold">{{ activity.label }}</p>
                                <p class="text-xs text-zinc-600">{{ timeLabel(activity.time) }}</p>
                            </div>
                        </div>

                        <div class="mt-3 grid grid-cols-3 gap-2">
                            <label
                                v-for="choice in choices"
                                :key="choice.label"
                                class="flex min-h-12 min-w-0 cursor-pointer items-center justify-center gap-1 rounded-xl border-2 px-1 py-2 text-sm font-bold motion-safe:transition-colors focus-within:ring-2 focus-within:ring-violet-500"
                                :class="form[activity.key] === choice.value
                                    ? choice.selectedClass
                                    : 'border-zinc-200 bg-white text-zinc-700'"
                            >
                                <input
                                    v-model="form[activity.key]"
                                    :name="activity.key"
                                    type="radio"
                                    :value="choice.value"
                                    class="sr-only"
                                />
                                <span v-if="form[activity.key] === choice.value" class="shrink-0" aria-hidden="true">✓</span>
                                {{ choice.label }}
                            </label>
                        </div>
                    </fieldset>
                </section>

                <section class="vote-premium-panel rounded-2xl border bg-white p-4">
                    <label class="flex items-center gap-2 font-black" for="meetup-comment">
                        <MessageSquare class="size-5 text-[#5200FF]" aria-hidden="true" />
                        ¿Algo que quieras comentar?
                    </label>

                    <textarea
                        id="meetup-comment"
                        v-model="form.comment"
                        rows="3"
                        maxlength="1000"
                        placeholder="Llegaré más tarde, llevo algo para cenar..."
                        class="mt-3 w-full rounded-xl border border-violet-200 bg-white px-3 py-3 text-zinc-900"
                    />

                    <p class="mt-1 text-xs text-zinc-600">
                        Opcional. Solo tú y el organizador podréis leerlo.
                    </p>
                </section>

                <AlertError
                    v-if="form.hasErrors || networkError"
                    title="Revisa tu respuesta"
                    :errors="[...Object.values(form.errors), ...(networkError ? [networkError] : [])]"
                />

                <button
                    type="submit"
                    :disabled="!ready || form.processing"
                    class="vote-premium-primary flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-[#5200FF] px-4 py-3 font-black text-white disabled:bg-zinc-300 disabled:text-zinc-700"
                >
                    <CheckCircle2 class="size-5" aria-hidden="true" />
                    {{ form.processing ? 'Guardando...' : 'Confirmar asistencia' }}
                </button>

                <button
                    v-if="ownResponse"
                    type="button"
                    class="min-h-11 w-full rounded-xl border border-violet-200 bg-white px-4 font-bold text-[#5200FF]"
                    @click="cancelEditing"
                >
                    Cancelar cambios
                </button>

                <p class="text-center text-xs text-zinc-600">
                    Puedes modificar tus planes mientras las confirmaciones estén abiertas.
                </p>
            </form>

            <section v-else-if="meetup.status !== 'cancelled'" class="vote-premium-panel mt-4 rounded-2xl border bg-white p-6 text-center">
                <h2 class="text-xl font-black">
                    Confirmaciones cerradas
                </h2>
                <p class="mt-2 text-sm text-zinc-600">
                    Ya no se admiten nuevas respuestas.
                </p>
            </section>

            <footer class="mt-6 text-center text-xs font-semibold text-zinc-500">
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
