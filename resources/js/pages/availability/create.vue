<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    CalendarSearch,
    ChevronLeft,
    ChevronRight,
    Clock,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import PlayerQuickAddDialog from '@/components/players/PlayerQuickAddDialog.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    appendCandidateDates,
    durationLabel,
    halfHours,
    monthGrid,
    monthTitle,
} from '@/lib/availability';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import { withPlayer } from '@/lib/player-quick-add';

interface Player {
    id: number;
    name: string;
    color: string | null;
}

interface Day {
    date: string;
    start: string;
    end: string;
}

const props = defineProps<{
    players: Player[];
    selfName: string;
    today: string;
    maxDate: string;
    maxDays: number;
    submissionKey: string;
    editingId: number | null;
    initial: {
        name: string;
        description: string | null;
        min_duration_minutes: number | null;
        responses_close_at: string | null;
        days: Day[];
        player_ids: number[];
        include_self: boolean;
        responded_player_ids: number[];
    } | null;
}>();

const times = halfHours();
const playerList = ref<Player[]>([...props.players]);
const firstDay = props.initial?.days[0];
const sameForAll = ref(
    !props.initial ||
        new Set(props.initial.days.map((day) => `${day.start}-${day.end}`))
            .size <= 1,
);
const common = ref({
    start: firstDay?.start ?? '17:00',
    end: firstDay?.end ?? '23:00',
});
const perDay = ref<Record<string, { start: string; end: string }>>(
    Object.fromEntries(
        (props.initial?.days ?? []).map((day) => [
            day.date,
            { start: day.start, end: day.end },
        ]),
    ),
);

const form = useForm({
    name: props.initial?.name ?? 'Sesión de juegos',
    description: props.initial?.description ?? '',
    dates: (props.initial?.days ?? []).map((day) => day.date),
    min_duration_minutes:
        props.initial?.min_duration_minutes ?? (null as number | null),
    responses_close_at: props.initial?.responses_close_at ?? '',
    player_ids: [...(props.initial?.player_ids ?? [])],
    include_self: props.initial?.include_self ?? true,
    submission_key: props.submissionKey,
});

/* Calendario de selección múltiple. */
const todayDate = new Date(`${props.today}T00:00:00Z`);
const view = ref({
    year: todayDate.getUTCFullYear(),
    month: todayDate.getUTCMonth(),
});
const weeks = computed(() => monthGrid(view.value.year, view.value.month));
const title = computed(() => monthTitle(view.value.year, view.value.month));
const canBack = computed(
    () =>
        view.value.year * 12 + view.value.month >
        todayDate.getUTCFullYear() * 12 + todayDate.getUTCMonth(),
);
const maxMonth = computed(
    () =>
        Number(props.maxDate.slice(0, 4)) * 12 +
        Number(props.maxDate.slice(5, 7)) -
        1,
);
const canForward = computed(
    () => view.value.year * 12 + view.value.month < maxMonth.value,
);
const weekdays = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
const atDateLimit = computed(() => form.dates.length >= props.maxDays);
const originalDates = new Set(
    (props.initial?.days ?? []).map((day) => day.date),
);

function shiftMonth(delta: number) {
    const index = view.value.year * 12 + view.value.month + delta;
    view.value = { year: Math.floor(index / 12), month: index % 12 };
}

function pickable(date: string) {
    return (
        originalDates.has(date) ||
        (date >= props.today && date <= props.maxDate)
    );
}

function toggleDate(date: string) {
    if (!pickable(date)) return;
    if (form.dates.includes(date)) {
        form.dates = form.dates.filter((value) => value !== date);
    } else if (!atDateLimit.value) {
        form.dates = [...form.dates, date].sort();
        perDay.value[date] ??= { ...common.value };
    }
}

function dateLabel(date: string) {
    return new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/* Atajos: fines de semana del mes a la vista. */
function pickWeekends() {
    const dates = weeks.value.flat().filter((date): date is string => {
        if (!date || !pickable(date)) return false;
        const day = new Date(`${date}T00:00:00Z`).getUTCDay();

        return day === 5 || day === 6;
    });
    form.dates = appendCandidateDates(form.dates, dates, props.maxDays);
    for (const date of form.dates) perDay.value[date] ??= { ...common.value };
}

const schedulePresets = [
    { label: 'Tarde', start: '17:00', end: '21:00' },
    { label: 'Noche', start: '20:00', end: '00:00' },
    { label: 'Tarde y noche', start: '17:00', end: '23:00' },
    { label: 'Todo el día', start: '10:00', end: '22:00' },
];

const durations = [null, 60, 120, 180, 240, 360];

function crosses(start: string, end: string) {
    return end <= start;
}

function spanLabel(start: string, end: string) {
    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    let minutes = eh * 60 + em - (sh * 60 + sm);
    if (minutes <= 0) minutes += 24 * 60;

    return durationLabel(minutes);
}

/* Invitados. */
const togglePlayer = (id: number) => {
    form.player_ids = form.player_ids.includes(id)
        ? form.player_ids.filter((value) => value !== id)
        : [...form.player_ids, id];
};
const toggleAll = () => {
    form.player_ids =
        form.player_ids.length === playerList.value.length
            ? []
            : playerList.value.map((player) => player.id);
};
const invitePlayer = (player: Player) => {
    playerList.value = withPlayer(playerList.value, player);
    if (!form.player_ids.includes(player.id))
        form.player_ids = [...form.player_ids, player.id];
};
const responded = computed(
    () => new Set(props.initial?.responded_player_ids ?? []),
);

const hint = computed((): string | null => {
    if (!form.name.trim()) return 'Ponle un nombre.';
    if (form.dates.length === 0)
        return 'Elige al menos un día en el calendario.';
    if (form.player_ids.length === 0) return 'Elige al menos a una persona.';

    return null;
});

const connectionError = ref('');

function submit() {
    if (form.processing || hint.value) return;
    connectionError.value = '';

    const transform = (
        data: typeof form.data extends () => infer T ? T : never,
    ) => ({
        name: data.name,
        description: data.description,
        min_duration_minutes: data.min_duration_minutes,
        responses_close_at: data.responses_close_at || null,
        player_ids: data.player_ids,
        include_self: data.include_self,
        submission_key: data.submission_key,
        days: data.dates.map((date) => ({
            date,
            ...(sameForAll.value
                ? common.value
                : (perDay.value[date] ?? common.value)),
        })),
    });

    const options = {
        preserveScroll: 'errors' as const,
        onNetworkError: () => {
            connectionError.value =
                'No hemos podido confirmar el guardado. Revisa tu conexión y vuelve a intentarlo.';
            return false as const;
        },
    };

    form.transform(transform);
    if (props.editingId)
        form.patch(`/availability/${props.editingId}`, options);
    else form.post('/availability', options);
}
</script>

<template>
    <Head :title="editingId ? 'Editar consulta' : 'Buscar fecha entre todos'" />

    <div
        class="clover-premium meetup-premium availability mx-auto box-border w-full max-w-3xl min-w-0 px-4 py-4 sm:px-6 sm:py-6"
    >
        <Link
            data-back-link
            :href="editingId ? `/availability/${editingId}` : '/meetups'"
            class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
        >
            ← {{ editingId ? 'Consulta' : 'Sesiones' }}
        </Link>

        <PhotoHero
            class="mt-3"
            :title="editingId ? 'Editar consulta' : 'Buscar fecha entre todos'"
            :subtitle="
                editingId
                    ? 'Las respuestas se conservan dentro del nuevo horario.'
                    : 'Propón días y deja que cada uno marque cuándo puede.'
            "
            kicker="Buscando fecha"
            :icon="CalendarSearch"
        />

        <form class="mt-4 space-y-3 sm:space-y-5" @submit.prevent="submit">
            <section class="premium-panel space-y-3 rounded-2xl p-3 sm:p-6">
                <label class="block text-sm font-semibold">
                    Nombre
                    <input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="premium-control mt-1 min-h-11 w-full rounded-xl px-3 py-2"
                    />
                </label>

                <div>
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="premium-heading text-lg font-black">
                            Días posibles
                        </h2>
                        <span
                            class="premium-ideal rounded-full px-3 py-1 text-xs font-bold"
                            aria-live="polite"
                        >
                            {{ form.dates.length }}
                            {{ form.dates.length === 1 ? 'día' : 'días' }}
                        </span>
                    </div>
                    <p class="premium-metadata mt-1 text-sm">
                        Toca todos los días que te valgan.
                    </p>

                    <div class="mt-3 flex items-center justify-between gap-2">
                        <button
                            type="button"
                            class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                            :disabled="!canBack"
                            aria-label="Mes anterior"
                            @click="shiftMonth(-1)"
                        >
                            <ChevronLeft class="size-5" aria-hidden="true" />
                        </button>
                        <p
                            class="premium-heading text-base font-black"
                            aria-live="polite"
                        >
                            {{ title }}
                        </p>
                        <button
                            type="button"
                            class="premium-outline inline-flex size-11 items-center justify-center rounded-xl"
                            :disabled="!canForward"
                            aria-label="Mes siguiente"
                            @click="shiftMonth(1)"
                        >
                            <ChevronRight class="size-5" aria-hidden="true" />
                        </button>
                    </div>

                    <div
                        class="mt-2 grid grid-cols-7 gap-1.5 text-center"
                        aria-hidden="true"
                    >
                        <span
                            v-for="weekday in weekdays"
                            :key="weekday"
                            class="premium-metadata text-xs font-bold"
                            >{{ weekday }}</span
                        >
                    </div>
                    <div
                        v-for="(week, index) in weeks"
                        :key="index"
                        class="mt-1.5 grid grid-cols-7 gap-1.5"
                    >
                        <template
                            v-for="(date, position) in week"
                            :key="date ?? `e${index}-${position}`"
                        >
                            <span v-if="!date" aria-hidden="true" />
                            <button
                                v-else
                                type="button"
                                class="av-cell flex min-h-11 w-full min-w-0 items-center justify-center rounded-xl text-sm font-black"
                                :data-date="date"
                                :data-picked="form.dates.includes(date)"
                                :aria-pressed="form.dates.includes(date)"
                                :aria-label="dateLabel(date)"
                                :disabled="
                                    !pickable(date) ||
                                    (atDateLimit && !form.dates.includes(date))
                                "
                                @click="toggleDate(date)"
                            >
                                {{ Number(date.slice(8)) }}
                            </button>
                        </template>
                    </div>

                    <p
                        v-if="atDateLimit"
                        class="premium-metadata mt-2 text-sm"
                        role="status"
                    >
                        Máximo de {{ maxDays }} días alcanzado. Quita alguno para
                        elegir otro.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="premium-pill min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-40"
                            :disabled="atDateLimit"
                            @click="pickWeekends"
                        >
                            Viernes y sábados de
                            {{ title.split(' ')[0].toLowerCase() }}
                        </button>
                        <button
                            v-if="form.dates.length"
                            type="button"
                            class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                            @click="form.dates = []"
                        >
                            Borrar días
                        </button>
                    </div>
                </div>
            </section>

            <section
                class="premium-panel space-y-3 rounded-2xl p-3 sm:p-6"
                aria-labelledby="schedule"
            >
                <h2
                    id="schedule"
                    class="premium-heading flex items-center gap-2 text-lg font-black"
                >
                    <Clock class="size-5" aria-hidden="true" />Horario
                </h2>

                <label
                    class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold"
                >
                    <input
                        v-model="sameForAll"
                        type="checkbox"
                        class="meetup-accent size-5 shrink-0"
                    />
                    El mismo horario todos los días
                </label>

                <template v-if="sameForAll">
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="preset in schedulePresets"
                            :key="preset.label"
                            type="button"
                            class="meetup-choice min-h-11 rounded-xl px-3 text-sm font-bold"
                            :aria-pressed="
                                common.start === preset.start &&
                                common.end === preset.end
                            "
                            @click="
                                common = {
                                    start: preset.start,
                                    end: preset.end,
                                }
                            "
                        >
                            {{ preset.label }}
                            <span class="premium-metadata font-semibold"
                                >{{ preset.start }}–{{ preset.end }}</span
                            >
                        </button>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="text-sm font-semibold">
                            Desde
                            <select
                                v-model="common.start"
                                class="premium-control mt-1 block min-h-11 rounded-xl px-3"
                            >
                                <option
                                    v-for="time in times"
                                    :key="time"
                                    :value="time"
                                >
                                    {{ time }}
                                </option>
                            </select>
                        </label>
                        <label class="text-sm font-semibold">
                            Hasta
                            <select
                                v-model="common.end"
                                class="premium-control mt-1 block min-h-11 rounded-xl px-3"
                            >
                                <option
                                    v-for="time in times"
                                    :key="time"
                                    :value="time"
                                >
                                    {{ time }}
                                </option>
                            </select>
                        </label>
                        <p class="premium-metadata pb-3 text-sm font-semibold">
                            {{ spanLabel(common.start, common.end)
                            }}{{
                                crosses(common.start, common.end)
                                    ? ' · termina al día siguiente'
                                    : ''
                            }}
                        </p>
                    </div>
                </template>

                <ul v-else class="space-y-2">
                    <li
                        v-if="!form.dates.length"
                        class="premium-metadata text-sm"
                    >
                        Elige primero los días.
                    </li>
                    <li
                        v-for="date in form.dates"
                        :key="date"
                        class="flex flex-wrap items-end gap-2 rounded-xl border border-[var(--premium-border)] p-2"
                    >
                        <p
                            class="premium-heading w-full text-sm font-black first-letter:uppercase"
                        >
                            {{ dateLabel(date) }}
                        </p>
                        <label class="text-xs font-semibold">
                            Desde
                            <select
                                v-model="perDay[date].start"
                                class="premium-control mt-1 block min-h-11 rounded-xl px-3 text-sm"
                            >
                                <option
                                    v-for="time in times"
                                    :key="time"
                                    :value="time"
                                >
                                    {{ time }}
                                </option>
                            </select>
                        </label>
                        <label class="text-xs font-semibold">
                            Hasta
                            <select
                                v-model="perDay[date].end"
                                class="premium-control mt-1 block min-h-11 rounded-xl px-3 text-sm"
                            >
                                <option
                                    v-for="time in times"
                                    :key="time"
                                    :value="time"
                                >
                                    {{ time }}
                                </option>
                            </select>
                        </label>
                        <p class="premium-metadata pb-3 text-xs font-semibold">
                            {{ spanLabel(perDay[date].start, perDay[date].end)
                            }}{{
                                crosses(perDay[date].start, perDay[date].end)
                                    ? ' · hasta el día siguiente'
                                    : ''
                            }}
                        </p>
                    </li>
                </ul>

                <div>
                    <p class="premium-heading text-sm font-bold">
                        Duración mínima útil
                    </p>
                    <p class="premium-metadata text-xs">
                        Solo se sugieren coincidencias al menos así de largas.
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="minutes in durations"
                            :key="String(minutes)"
                            type="button"
                            class="meetup-choice min-h-11 rounded-xl px-3 text-sm font-bold"
                            :aria-pressed="
                                form.min_duration_minutes === minutes
                            "
                            @click="form.min_duration_minutes = minutes"
                        >
                            {{
                                minutes === null
                                    ? 'Sin mínimo'
                                    : durationLabel(minutes)
                            }}
                        </button>
                    </div>
                </div>

                <label class="block text-sm font-semibold">
                    Responder antes de
                    <span class="premium-metadata font-normal">(opcional)</span>
                    <input
                        v-model="form.responses_close_at"
                        type="datetime-local"
                        class="premium-control mt-1 min-h-11 w-full rounded-xl px-3 py-2 sm:w-auto"
                    />
                </label>
            </section>

            <section
                class="premium-panel rounded-2xl p-3 sm:p-6"
                aria-labelledby="who"
            >
                <h2
                    id="who"
                    class="premium-heading flex items-center gap-2 text-lg font-black"
                >
                    <UsersRound class="size-5" aria-hidden="true" />¿Con quién?
                </h2>

                <label
                    class="mt-3 flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold"
                >
                    <input
                        v-model="form.include_self"
                        type="checkbox"
                        class="meetup-accent size-5 shrink-0"
                    />
                    Yo también marco mi disponibilidad ({{ selfName }})
                </label>

                <div
                    class="mt-2 flex flex-wrap items-center justify-between gap-2"
                >
                    <span
                        class="premium-ideal rounded-full px-3 py-1.5 text-xs font-bold"
                        >{{ form.player_ids.length }}
                        {{
                            form.player_ids.length === 1
                                ? 'invitado'
                                : 'invitados'
                        }}</span
                    >
                    <button
                        v-if="playerList.length"
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        @click="toggleAll"
                    >
                        {{
                            form.player_ids.length === playerList.length
                                ? 'Quitar todos'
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
                        class="meetup-choice flex min-h-11 min-w-0 items-center gap-1.5 rounded-xl p-2 text-left"
                        :data-player="player.id"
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
                            >{{ player.name }}</span
                        >
                        <span
                            aria-hidden="true"
                            class="meetup-choice-check flex size-4 shrink-0 items-center justify-center rounded-full text-[10px] font-black"
                            :class="
                                form.player_ids.includes(player.id)
                                    ? 'opacity-100'
                                    : 'opacity-0'
                            "
                            >✓</span
                        >
                    </button>
                </div>
                <p
                    v-if="
                        editingId &&
                        initial?.player_ids.some(
                            (id) =>
                                responded.has(id) &&
                                !form.player_ids.includes(id),
                        )
                    "
                    class="premium-pill mt-2 rounded-xl px-3 py-2 text-sm font-semibold"
                >
                    Quitar a alguien que ya ha respondido borra su
                    disponibilidad.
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

            <details
                class="premium-panel rounded-2xl p-3 sm:p-6"
                :open="!!form.description"
            >
                <summary
                    class="premium-heading min-h-11 cursor-pointer py-2 text-base font-black"
                >
                    Mensaje para tus amigos
                </summary>
                <textarea
                    v-model="form.description"
                    rows="3"
                    maxlength="2000"
                    class="premium-control mt-2 w-full rounded-xl px-3 py-2"
                    placeholder="Por ejemplo: en casa de Olga; traed algo de picar."
                />
            </details>

            <AlertError
                v-if="form.hasErrors || connectionError"
                title="Revisa la consulta"
                :errors="[
                    ...Object.values(form.errors),
                    ...(connectionError ? [connectionError] : []),
                ]"
            />

            <!-- Fija abajo solo cuando ya se puede crear: mientras falta algo, al
                 final del formulario con su aviso, sin tapar lo que queda por rellenar. -->
            <div
                :class="
                    hint
                        ? 'static'
                        : 'sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none'
                "
            >
                <p
                    v-if="hint && !form.processing"
                    aria-live="polite"
                    class="premium-metadata mb-2 px-2 text-sm sm:px-0"
                >
                    {{ hint }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing || hint !== null"
                    class="premium-primary min-h-12 w-full rounded-xl px-5 py-3 font-black disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {{
                        form.processing
                            ? 'Guardando…'
                            : editingId
                              ? 'Guardar cambios'
                              : `Crear y compartir con ${form.player_ids.length} ${form.player_ids.length === 1 ? 'persona' : 'personas'}`
                    }}
                </button>
            </div>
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
