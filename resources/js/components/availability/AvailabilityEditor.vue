<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, ChevronDown, CircleHelp, Eraser, Sparkles } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    applyToDays,
    daySummary,
    draftFromRanges,
    halfHours,
    hourGroups,
    paint,
    presets,
    rangesFromDraft,
    sameDraft,
    type AvailabilityRange,
    type AvailabilityWindow,
    type Brush,
    type Draft,
} from '@/lib/availability';

/*
 * Editor de disponibilidad: marcar varios días, aplicarles el mismo horario
 * y afinar cada día media hora a media hora. Se guarda de una vez; si otra
 * pestaña o el organizador guardaron antes, avisa sin perder lo marcado.
 */
const props = withDefaults(
    defineProps<{
        windows: AvailabilityWindow[];
        ranges: AvailabilityRange[];
        unavailable: boolean;
        responded: boolean;
        version: number;
        revision: number;
        saveUrl: string;
        acceptsResponses: boolean;
        /** «Tu disponibilidad» o la de otro, cuando el organizador la marca por él. */
        subject?: string | null;
        stickyOffset?: string;
    }>(),
    { subject: null, stickyOffset: '0.75rem' },
);

const emit = defineEmits<{ saved: [] }>();

const draft = ref<Draft>(draftFromRanges(props.ranges));
const baseline = ref<Draft>(draftFromRanges(props.ranges));
const noneAtAll = ref(props.unavailable);
const baselineNone = ref(props.unavailable);
const brush = ref<Brush>('yes');
const selected = ref<number[]>([]);
const openDay = ref<number | null>(null);
const custom = ref(false);
const customFrom = ref(props.windows[0]?.start_time ?? '18:00');
const customTo = ref(props.windows[0]?.end_label ?? '22:00');
const saving = ref(false);
const message = ref<{ tone: 'ok' | 'warn' | 'error'; text: string } | null>(
    null,
);
const times = halfHours();

const editable = computed(() => props.acceptsResponses);
const upcoming = computed(() => props.windows.filter((window) => !window.past));
const dirty = computed(
    () =>
        !sameDraft(draft.value, baseline.value) ||
        noneAtAll.value !== baselineNone.value,
);
const marked = computed(() => rangesFromDraft(draft.value).length > 0);
const selectedWindows = computed(() =>
    props.windows.filter((window) => selected.value.includes(window.id)),
);
const presetChoices = computed(() =>
    selectedWindows.value[0] ? presets(selectedWindows.value[0]) : [],
);
const canSave = computed(
    () =>
        editable.value &&
        !saving.value &&
        (marked.value || noneAtAll.value) &&
        (dirty.value || !props.responded),
);

const brushes: Array<{ value: Brush; label: string; tone: string }> = [
    { value: 'yes', label: 'Puedo', tone: 'yes' },
    { value: 'maybe', label: 'Quizá', tone: 'maybe' },
    { value: 'clear', label: 'Borrar', tone: 'clear' },
];

// Lo que llega del servidor tras guardar o recargar. Si hay cambios sin
// guardar, se conservan: solo se actualiza la versión de referencia.
watch(
    () => [props.version, props.revision],
    () => {
        const server = draftFromRanges(props.ranges);
        if (!dirty.value) {
            draft.value = server;
            noneAtAll.value = props.unavailable;
        }
        baseline.value = server;
        baselineNone.value = props.unavailable;
    },
);

function toggleDay(id: number) {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id];
}

function selectAll() {
    selected.value =
        selected.value.length === upcoming.value.length
            ? []
            : upcoming.value.map((window) => window.id);
}

function apply(range: 'all' | { from: string; to: string }) {
    if (!editable.value || selected.value.length === 0) return;
    noneAtAll.value = false;
    draft.value = applyToDays(
        draft.value,
        props.windows,
        selected.value,
        range,
        brush.value,
    );
    const count = selected.value.length;
    message.value = {
        tone: 'ok',
        text:
            brush.value === 'clear'
                ? `Borrado en ${count} ${count === 1 ? 'día' : 'días'}.`
                : `Aplicado a ${count} ${count === 1 ? 'día' : 'días'}. Guarda cuando termines.`,
    };
}

function applyPreset(key: string, from: string, to: string) {
    apply(key === 'all' ? 'all' : { from, to });
}

function markNone() {
    if (!editable.value) return;
    noneAtAll.value = !noneAtAll.value;
    if (noneAtAll.value) {
        draft.value = {};
        selected.value = [];
    }
}

/* Pintar arrastrando el dedo o el ratón por la rejilla de un día. */
let stroke: { window: number; brush: Brush } | null = null;

function stateAt(windowId: number, index: number) {
    return draft.value[windowId]?.[index] ?? null;
}

function startStroke(event: PointerEvent, windowId: number, index: number) {
    if (!editable.value) return;
    event.preventDefault();
    (event.currentTarget as HTMLElement | null)
        ?.closest<HTMLElement>('[data-grid]')
        ?.setPointerCapture?.(event.pointerId);
    // Tocar una media hora que ya tiene ese estado la borra.
    stroke = {
        window: windowId,
        brush:
            brush.value !== 'clear' && stateAt(windowId, index) === brush.value
                ? 'clear'
                : brush.value,
    };
    noneAtAll.value = false;
    draft.value = paint(draft.value, windowId, index, index + 1, stroke.brush);
}

function moveStroke(event: PointerEvent) {
    if (!stroke) return;
    const target = document
        .elementFromPoint(event.clientX, event.clientY)
        ?.closest<HTMLElement>('[data-slot]');
    if (!target || Number(target.dataset.window) !== stroke.window) return;
    const index = Number(target.dataset.slot);
    draft.value = paint(
        draft.value,
        stroke.window,
        index,
        index + 1,
        stroke.brush,
    );
}

function endStroke() {
    stroke = null;
}

/* Con teclado, cada media hora es un botón. */
function keySlot(event: MouseEvent, windowId: number, index: number) {
    if (event.detail !== 0 || !editable.value) return;
    const next =
        brush.value !== 'clear' && stateAt(windowId, index) === brush.value
            ? 'clear'
            : brush.value;
    noneAtAll.value = false;
    draft.value = paint(draft.value, windowId, index, index + 1, next);
}

function slotLabel(window: AvailabilityWindow, index: number) {
    const state = stateAt(window.id, index);
    const to = window.slots[index + 1]?.label ?? window.end_label;

    return `${window.short_label}, ${window.slots[index].label} a ${to}: ${state === 'yes' ? 'puedo' : state === 'maybe' ? 'quizá' : 'sin marcar'}`;
}

function coverage(window: AvailabilityWindow) {
    const states = draft.value[window.id] ?? {};

    return window.slots.map((slot) => states[slot.index] ?? null);
}

function save() {
    if (!canSave.value) return;
    saving.value = true;
    message.value = null;

    router.put(
        props.saveUrl,
        {
            ranges: rangesFromDraft(draft.value).map((range) => ({ ...range })),
            unavailable: noneAtAll.value,
            version: props.version,
            revision: props.revision,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                baseline.value = draftFromRanges(rangesFromDraft(draft.value));
                baselineNone.value = noneAtAll.value;
                message.value = {
                    tone: 'ok',
                    text: 'Guardado. Puedes cambiarlo hasta que se cierre.',
                };
                emit('saved');
            },
            onError: (errors) => {
                const stale = errors.version ?? errors.revision;
                message.value = stale
                    ? {
                          tone: 'warn',
                          text: `${stale} Lo que has marcado sigue aquí.`,
                      }
                    : {
                          tone: 'error',
                          text:
                              Object.values(errors)[0] ??
                              'No se ha podido guardar.',
                      };
            },
            onNetworkError: () => {
                message.value = {
                    tone: 'error',
                    text: 'Sin conexión: no se ha guardado. Lo marcado sigue aquí; inténtalo de nuevo.',
                };
                return false;
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function beforeUnload(event: BeforeUnloadEvent) {
    if (dirty.value && editable.value) event.preventDefault();
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));
</script>

<template>
    <div class="space-y-3" data-availability-editor>
        <p
            v-if="!editable"
            class="premium-pill rounded-2xl px-4 py-3 text-sm font-semibold"
        >
            La consulta está cerrada: esto es lo que quedó marcado.
        </p>

        <!-- 1 · Días -->
        <section
            class="premium-panel rounded-2xl p-3 sm:p-5"
            aria-labelledby="av-days"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="av-days" class="premium-heading text-base font-black">
                    <span
                        class="av-star mr-1.5 inline-flex size-6 items-center justify-center rounded-full text-xs"
                        aria-hidden="true"
                        >1</span
                    >
                    {{
                        subject
                            ? `Días que puede ${subject}`
                            : 'Marca los días que te vienen bien'
                    }}
                </h3>
                <button
                    v-if="editable && upcoming.length > 1"
                    type="button"
                    class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="selectAll"
                >
                    {{
                        selected.length === upcoming.length
                            ? 'Ninguno'
                            : 'Todos'
                    }}
                </button>
            </div>
            <p class="premium-metadata mt-1 text-sm">
                Toca varios días para darles el mismo horario de una vez.
            </p>

            <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                <button
                    v-for="window in windows"
                    :key="window.id"
                    type="button"
                    :data-day="window.date"
                    :aria-pressed="selected.includes(window.id)"
                    :disabled="!editable || window.past"
                    :aria-label="`${window.label}, de ${window.start_time} a ${window.end_label}. ${daySummary(window, draft)}`"
                    class="av-cell flex min-h-[4.75rem] min-w-0 flex-col items-center justify-center gap-0.5 rounded-2xl px-1 py-2"
                    :data-picked="selected.includes(window.id)"
                    @click="toggleDay(window.id)"
                >
                    <span class="text-xs font-bold uppercase">{{
                        window.weekday
                    }}</span>
                    <span class="text-xl leading-none font-black">{{
                        window.day
                    }}</span>
                    <span class="text-xs font-semibold">{{
                        window.month
                    }}</span>
                    <span
                        class="mt-1 flex h-1.5 w-full max-w-14 overflow-hidden rounded-full bg-current/15"
                        aria-hidden="true"
                    >
                        <span
                            v-for="(state, index) in coverage(window)"
                            :key="index"
                            class="h-full flex-1"
                            :class="
                                state === 'yes'
                                    ? 'bg-current'
                                    : state === 'maybe'
                                      ? 'bg-current/50'
                                      : ''
                            "
                        />
                    </span>
                </button>
            </div>
        </section>

        <!-- 2 · Horario para los días marcados -->
        <section
            v-if="editable"
            class="premium-panel rounded-2xl p-3 sm:p-5"
            aria-labelledby="av-hours"
            :aria-disabled="selected.length === 0"
        >
            <h3 id="av-hours" class="premium-heading text-base font-black">
                <span
                    class="av-star mr-1.5 inline-flex size-6 items-center justify-center rounded-full text-xs"
                    aria-hidden="true"
                    >2</span
                >
                ¿A qué horas?
                <span
                    v-if="selected.length"
                    class="premium-metadata text-sm font-semibold"
                >
                    · {{ selected.length }}
                    {{ selected.length === 1 ? 'día' : 'días' }}
                </span>
            </h3>

            <div
                class="av-segment mt-3 w-full"
                role="group"
                aria-label="Qué marcar"
            >
                <button
                    v-for="option in brushes"
                    :key="option.value"
                    type="button"
                    :data-tone="option.tone"
                    :aria-pressed="brush === option.value"
                    class="flex min-h-12 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-1 text-sm leading-tight font-black sm:flex-row sm:gap-1.5"
                    @click="brush = option.value"
                >
                    <Check
                        v-if="option.value === 'yes'"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <CircleHelp
                        v-else-if="option.value === 'maybe'"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <Eraser v-else class="size-4" aria-hidden="true" />
                    {{ option.label }}
                </button>
            </div>

            <p
                v-if="selected.length === 0"
                class="premium-metadata mt-3 text-sm font-semibold"
            >
                Elige primero uno o varios días arriba, o toca las medias horas
                de cada día más abajo.
            </p>
            <template v-else>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button
                        v-for="preset in presetChoices"
                        :key="preset.key"
                        type="button"
                        class="premium-pill min-h-11 rounded-xl px-3 text-sm font-bold"
                        @click="applyPreset(preset.key, preset.from, preset.to)"
                    >
                        {{
                            preset.key === 'all'
                                ? 'Todo el horario'
                                : preset.label
                        }}
                    </button>
                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        :aria-expanded="custom"
                        @click="custom = !custom"
                    >
                        Otra hora…
                    </button>
                </div>
                <div v-if="custom" class="mt-3 flex flex-wrap items-end gap-2">
                    <label class="text-sm font-semibold">
                        Desde
                        <select
                            v-model="customFrom"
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
                            v-model="customTo"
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
                    <button
                        type="button"
                        class="premium-primary min-h-11 rounded-xl px-4 text-sm font-black"
                        @click="apply({ from: customFrom, to: customTo })"
                    >
                        Aplicar a {{ selected.length }}
                        {{ selected.length === 1 ? 'día' : 'días' }}
                    </button>
                </div>
            </template>
        </section>

        <!-- 3 · Cada día, media hora a media hora -->
        <section
            class="premium-panel rounded-2xl p-3 sm:p-5"
            aria-labelledby="av-detail"
        >
            <h3 id="av-detail" class="premium-heading text-base font-black">
                <span
                    class="av-star mr-1.5 inline-flex size-6 items-center justify-center rounded-full text-xs"
                    aria-hidden="true"
                    >3</span
                >
                {{
                    subject ? 'Su horario, día a día' : 'Tu horario, día a día'
                }}
            </h3>
            <p class="premium-metadata mt-1 text-sm">
                Abre un día y toca o arrastra por las medias horas. Cada día
                puede tener varias franjas.
            </p>

            <ul class="mt-3 space-y-2">
                <li
                    v-for="window in windows"
                    :key="window.id"
                    class="rounded-2xl border border-[var(--premium-border)]"
                >
                    <button
                        type="button"
                        class="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left"
                        :aria-expanded="openDay === window.id"
                        :aria-controls="`av-grid-${window.id}`"
                        @click="
                            openDay = openDay === window.id ? null : window.id
                        "
                    >
                        <span class="min-w-0 flex-1">
                            <span
                                class="premium-heading block text-sm font-black"
                                >{{ window.label }}</span
                            >
                            <span
                                class="premium-metadata block text-xs font-semibold"
                            >
                                {{ window.start_time }}–{{ window.end_label
                                }}{{
                                    window.crosses_midnight
                                        ? ' (día siguiente)'
                                        : ''
                                }}
                                ·
                                {{
                                    noneAtAll
                                        ? 'No puedo'
                                        : daySummary(window, draft)
                                }}
                            </span>
                            <span
                                class="av-track mt-1.5 flex h-2 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(state, index) in coverage(window)"
                                    :key="index"
                                    class="h-full flex-1"
                                    :class="
                                        state === 'yes'
                                            ? 'av-yes'
                                            : state === 'maybe'
                                              ? 'av-maybe'
                                              : ''
                                    "
                                />
                            </span>
                        </span>
                        <ChevronDown
                            class="size-5 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="openDay === window.id ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>

                    <div
                        v-if="openDay === window.id"
                        :id="`av-grid-${window.id}`"
                        data-grid
                        class="flex touch-none flex-wrap gap-x-1.5 gap-y-2 px-3 pb-3 select-none"
                        role="group"
                        :aria-label="`Medias horas del ${window.label}`"
                        @pointermove="moveStroke"
                        @pointerup="endStroke"
                        @pointercancel="endStroke"
                    >
                        <div
                            v-for="group in hourGroups(window.slots)"
                            :key="`${group.label}-${group.slots[0].index}`"
                            class="min-w-[3.25rem] flex-1 basis-[3.25rem]"
                        >
                            <div class="flex gap-0.5">
                                <button
                                    v-for="slot in group.slots"
                                    :key="slot.index"
                                    type="button"
                                    :data-slot="slot.index"
                                    :data-window="window.id"
                                    :data-state="
                                        stateAt(window.id, slot.index) ?? 'none'
                                    "
                                    :data-hour="slot.minute === 0"
                                    :disabled="!editable || window.past"
                                    :aria-label="slotLabel(window, slot.index)"
                                    class="av-slot h-11 min-w-0 flex-1 rounded-lg"
                                    @pointerdown="
                                        startStroke(
                                            $event,
                                            window.id,
                                            slot.index,
                                        )
                                    "
                                    @click="
                                        keySlot($event, window.id, slot.index)
                                    "
                                />
                            </div>
                            <span
                                class="premium-metadata mt-0.5 block text-xs font-bold tabular-nums"
                                aria-hidden="true"
                                >{{ group.slots[0].label }}</span
                            >
                        </div>
                    </div>
                </li>
            </ul>

            <div v-if="editable" class="mt-3 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    :aria-pressed="noneAtAll"
                    class="meetup-choice min-h-11 rounded-xl px-3 text-sm font-bold"
                    data-none
                    @click="markNone"
                >
                    {{
                        subject
                            ? `${subject} no puede ningún día`
                            : 'No puedo ningún día'
                    }}
                </button>
                <span
                    class="premium-metadata flex items-center gap-3 text-xs font-semibold"
                    aria-hidden="true"
                >
                    <span class="flex items-center gap-1"
                        ><span
                            class="av-dot inline-block size-3 rounded-full"
                            data-state="yes"
                        />Puedo</span
                    >
                    <span class="flex items-center gap-1"
                        ><span
                            class="av-dot inline-block size-3 rounded-full"
                            data-state="maybe"
                        />Quizá</span
                    >
                </span>
            </div>
        </section>

        <div
            v-if="editable && (dirty || responded || message)"
            class="sticky z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md"
            :style="{ bottom: stickyOffset }"
        >
            <p
                v-if="message"
                role="status"
                class="mb-2 rounded-xl px-3 py-2 text-sm font-semibold"
                :class="
                    message.tone === 'ok'
                        ? 'premium-pill'
                        : message.tone === 'warn'
                          ? 'premium-ideal'
                          : 'bg-destructive/10 text-destructive'
                "
            >
                {{ message.text }}
            </p>
            <button
                type="button"
                data-save
                :disabled="!canSave"
                class="premium-primary flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-5 py-3 font-black disabled:cursor-not-allowed disabled:opacity-40"
                @click="save"
            >
                <Sparkles
                    v-if="!dirty && responded"
                    class="size-5"
                    aria-hidden="true"
                />
                {{
                    saving
                        ? 'Guardando…'
                        : !dirty && responded
                          ? 'Guardado'
                          : !marked && !noneAtAll
                            ? 'Marca alguna franja para guardar'
                            : subject
                              ? `Guardar la disponibilidad de ${subject}`
                              : 'Guardar mi disponibilidad'
                }}
            </button>
        </div>
    </div>
</template>
