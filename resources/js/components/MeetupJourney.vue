<script setup lang="ts">
import { slotNameLower } from '@/lib/session-slots';
import { Link, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    Check,
    Dices,
    Lock,
    Redo2,
    Sparkles,
    Trophy,
    Vote,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { pushDescription } from '@/lib/push-copy';
import PushOptIn from '@/components/PushOptIn.vue';
import type {
    JourneyPhase,
    JourneyGame,
    JourneySlotState,
    JourneyStep,
    MeetupJourney,
} from '@/types/meetup-journey';

const props = withDefaults(
    defineProps<{
        journey: MeetupJourney;
        /** Intervalo de comprobación de fases nuevas (ms). */
        pollInterval?: number;
        /**
         * Dentro del panel del organizador, que sigue el tema claro u oscuro.
         * La página del invitado no lo usa: su modo oscuro va en public-dark.css.
         */
        themed?: boolean;
        /** La página coloca el aviso de notificaciones en otro sitio. */
        hidePush?: boolean;
    }>(),
    { pollInterval: 20000 },
);

const icons: Record<JourneyPhase, typeof Vote> = {
    attendance: CalendarCheck,
    voting: Vote,
    result: Trophy,
    play: Dices,
};

const slotStateLabels: Record<JourneySlotState, string> = {
    pending: 'En preparación',
    voting: 'Votación abierta',
    result: 'Con resultado',
    played: 'Jugado',
    skipped: 'Sin votación',
};

// Debajo de «Primera/Segunda partida»: lo que le toca hacer al invitado o el juego elegido.
const gameStatus = (game: JourneyGame) => {
    if (game.tied) return 'Empate';
    if (game.needs_vote) return 'Falta tu voto';
    if (game.voted) return 'Ya has votado';
    if (game.state === 'result' && game.winner) return game.winner;
    return slotStateLabels[game.state];
};

type StepView = JourneyStep['status'] | 'partial';

const statusLabels: Record<StepView, string> = {
    current: 'en curso',
    done: 'completada',
    locked: 'bloqueada',
    skipped: 'no habrá',
    partial: 'registrada en parte, falta algún turno',
};

// «Partida» con algún turno ya jugado pero la sesión sin completar: se
// pinta como hecha, pero sin el tick ni anunciarse como completada.
const stepStatus = (step: JourneyStep): StepView =>
    step.key === 'play' &&
    step.status === 'done' &&
    props.journey.completed === false
        ? 'partial'
        : step.status;

/*
|--------------------------------------------------------------------------
| Mensaje de la fase
|--------------------------------------------------------------------------
*/

const status = (phase: JourneyPhase) =>
    props.journey.steps.find((step) => step.key === phase)?.status;

const headline = computed(() => {
    const current = props.journey.current;
    const games = props.journey.games ?? [];
    // Con dos juegos, el titular habla del que se está mirando: el juego 2
    // puede seguir pendiente aunque el 1 ya se haya jugado.
    const selected =
        games.length > 1
            ? games.find((game) => game.slot === props.journey.slot)
            : undefined;

    // Quien no ha respondido puede apuntarse aunque la votación ya esté en
    // marcha: en su vista de asistencia, lo primero es eso.
    if (
        props.journey.phase === 'attendance' &&
        status('attendance') === 'current' &&
        status('voting') !== 'locked' &&
        status('voting') !== 'skipped'
    ) {
        return 'Todavía no has confirmado si vienes.';
    }

    if (selected?.state === 'played') {
        return games.every((game) => game.state === 'played')
            ? '¡Partida registrada! Así fue la sesión.'
            : `¡Partida registrada! Así fue la ${slotNameLower(selected.slot)}.`;
    }

    if (selected?.state === 'voting') {
        return 'La votación está abierta.';
    }

    if (selected?.state === 'result') {
        if (selected.tied)
            return 'Hay empate. El organizador decidirá el juego.';
        const winners = games.map((game) =>
            game.state === 'result' ? game.winner : null,
        );
        if (winners.every(Boolean)) {
            return `Juegos elegidos: ${winners.join(' y ')}.`;
        }
        return selected.winner
            ? `Juego elegido: ${selected.winner}.`
            : 'Ya hay juego elegido.';
    }

    if (current === 'play' && !selected) {
        return '¡Partida registrada! Así fue la sesión.';
    }

    if (status('voting') === 'current') {
        return 'La votación está abierta.';
    }

    if (current === 'result') {
        return props.journey.tied
            ? 'Hay empate. El organizador decidirá el juego.'
            : 'Ya hay juego elegido.';
    }

    if (status('voting') === 'skipped') {
        return status('attendance') === 'current'
            ? 'Confirma tu asistencia. Esta vez el organizador elige los juegos.'
            : 'Asistencia cerrada. El organizador ha elegido los juegos.';
    }

    if (status('attendance') === 'current' && props.journey.responded) {
        return 'Respuesta guardada. Ya puedes proponer juegos.';
    }

    return status('attendance') === 'current'
        ? 'Confirma tu asistencia y propón juegos.'
        : 'Asistencia cerrada. La votación aparecerá aquí cuando se abra.';
});

/*
|--------------------------------------------------------------------------
| Detectar fases nuevas sin recargar
|--------------------------------------------------------------------------
*/

const hasUpdate = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
let checking = false;

const checkForUpdates = async () => {
    const url = props.journey.status_url;

    if (!url || checking || hasUpdate.value || document.hidden) {
        return;
    }

    checking = true;

    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });

        if (response.ok) {
            const data = (await response.json()) as { signature?: string };
            hasUpdate.value =
                typeof data.signature === 'string' &&
                data.signature !== props.journey.signature;
        }
    } catch {
        // Sin conexión: se vuelve a intentar en la siguiente comprobación.
    } finally {
        checking = false;
    }
};

const onVisibilityChange = () => {
    if (!document.hidden) void checkForUpdates();
};

onMounted(() => {
    if (!props.journey.status_url) return;

    timer = setInterval(checkForUpdates, props.pollInterval);
    document.addEventListener('visibilitychange', onVisibilityChange);
});

onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisibilityChange);
});

const openLatest = () => {
    if (!props.journey.home_url) return;

    hasUpdate.value = false;
    router.visit(props.journey.home_url);
};
</script>

<template>
    <nav
        aria-label="Fases de la sesión"
        :class="
            themed
                ? 'pt-1'
                : 'vote-premium-panel rounded-2xl border bg-white p-3 sm:p-4'
        "
    >
        <ol class="grid grid-cols-4 gap-1">
            <li
                v-for="(step, index) in journey.steps"
                :key="step.key"
                class="relative min-w-0"
            >
                <!-- Línea que une las fases -->
                <span
                    v-if="index > 0"
                    aria-hidden="true"
                    class="absolute top-6 right-1/2 z-0 h-0.5 w-full -translate-y-1/2"
                    :class="[
                        stepStatus(step) === 'locked'
                            ? 'bg-zinc-200'
                            : 'bg-brand/45',
                        {
                            'dark:bg-zinc-700':
                                themed && stepStatus(step) === 'locked',
                        },
                    ]"
                />

                <component
                    :is="step.url ? Link : 'div'"
                    :href="step.url ?? undefined"
                    preserve-scroll
                    class="group relative z-10 flex flex-col items-center gap-1.5 rounded-xl px-0.5 py-1 text-center outline-none focus-visible:ring-2 focus-visible:ring-brand max-[359px]:px-0"
                    :aria-current="
                        journey.phase === step.key ? 'step' : undefined
                    "
                    :aria-label="`${step.label}: ${statusLabels[stepStatus(step)]}`"
                    :data-step-status="stepStatus(step)"
                >
                    <span
                        class="relative flex size-10 items-center justify-center rounded-full border-2 transition"
                        :class="{
                            'border-brand bg-brand text-highlight-ink shadow-md shadow-brand/25':
                                stepStatus(step) === 'current',
                            'border-brand bg-violet-50 text-brand-ink': [
                                'done',
                                'partial',
                            ].includes(stepStatus(step)),
                            'border-zinc-200 bg-zinc-50 text-zinc-400':
                                stepStatus(step) === 'locked',
                            'border-dashed border-zinc-300 bg-white text-zinc-400':
                                stepStatus(step) === 'skipped',
                            'ring-4 ring-highlight/80':
                                journey.phase === step.key,
                            'dark:bg-brand/20 dark:text-brand-ink-soft':
                                themed &&
                                ['done', 'partial'].includes(stepStatus(step)),
                            'dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-500':
                                themed && stepStatus(step) === 'locked',
                            'dark:border-zinc-600 dark:bg-transparent':
                                themed && stepStatus(step) === 'skipped',
                        }"
                    >
                        <Check
                            v-if="stepStatus(step) === 'done'"
                            class="size-5"
                            :stroke-width="3"
                            aria-hidden="true"
                        />
                        <Lock
                            v-else-if="stepStatus(step) === 'locked'"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <Redo2
                            v-else-if="stepStatus(step) === 'skipped'"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <component
                            :is="icons[step.key]"
                            v-else
                            class="size-5"
                            aria-hidden="true"
                        />
                        <span
                            v-if="stepStatus(step) === 'current'"
                            aria-hidden="true"
                            class="journey-pulse absolute inset-0 rounded-full"
                        />
                    </span>

                    <span
                        class="max-w-full truncate text-[11px] leading-tight font-bold max-[359px]:text-[10px] sm:text-xs"
                        :class="
                            journey.phase === step.key
                                ? 'text-brand-ink'
                                : stepStatus(step) === 'locked' ||
                                    stepStatus(step) === 'skipped'
                                  ? themed
                                      ? 'text-zinc-500 dark:text-zinc-400'
                                      : 'text-zinc-500'
                                  : themed
                                    ? 'text-zinc-700 dark:text-zinc-300'
                                    : 'text-zinc-700'
                        "
                    >
                        {{ step.label }}
                    </span>
                </component>
            </li>
        </ol>

        <p
            class="mt-2 text-center font-semibold"
            :class="
                themed
                    ? 'premium-metadata text-xs'
                    : 'border-t border-zinc-100 pt-2.5 text-sm text-zinc-700'
            "
        >
            <template v-if="themed">Ven: «{{ headline }}»</template>
            <template v-else>{{ headline }}</template>
        </p>

        <!-- Turnos de juego cuando la sesión tiene dos partidas -->
        <div
            v-if="journey.games.length && journey.phase !== 'attendance'"
            class="mt-2.5 grid grid-cols-2 gap-2"
            role="group"
            aria-label="Elegir partida"
        >
            <component
                :is="game.url ? Link : 'div'"
                v-for="game in journey.games"
                :key="game.slot"
                :href="game.url ?? undefined"
                preserve-scroll
                class="flex min-h-11 min-w-0 flex-col items-center justify-center rounded-xl border px-2 py-1.5 text-center transition"
                :class="[
                    journey.slot === game.slot
                        ? 'border-brand bg-brand text-white'
                        : 'border-violet-200 bg-white text-brand-ink hover:bg-violet-50',
                    {
                        'dark:border-zinc-700 dark:bg-zinc-900 dark:text-brand-ink-soft dark:hover:bg-zinc-800':
                            themed && journey.slot !== game.slot,
                    },
                ]"
                :aria-current="journey.slot === game.slot ? 'true' : undefined"
            >
                <span class="text-sm font-black">{{ game.label }}</span>
                <span
                    class="max-w-full truncate text-[11px] font-semibold"
                    :class="
                        journey.slot === game.slot
                            ? 'text-violet-100'
                            : game.needs_vote
                              ? 'font-bold text-highlight-ink'
                              : 'text-zinc-500'
                    "
                >
                    {{ gameStatus(game) }}
                </span>
            </component>
        </div>

        <PushOptIn
            v-if="journey.push && !themed && !hidePush"
            :public-key="journey.push.public_key"
            :url="journey.push.url"
            :description="pushDescription(journey.phase)"
        />
    </nav>

    <!-- Aviso de fase nueva -->
    <Transition
        enter-from-class="translate-y-6 opacity-0"
        enter-active-class="transition duration-300"
        leave-to-class="translate-y-6 opacity-0"
        leave-active-class="transition duration-200"
    >
        <div
            v-if="hasUpdate"
            role="status"
            class="fixed inset-x-3 bottom-4 z-50 mx-auto mb-[var(--bottom-nav-offset,0px)] flex max-w-md items-center gap-3 rounded-2xl bg-hero-deep p-3 pl-4 text-white shadow-2xl ring-1 ring-white/10"
        >
            <Sparkles
                class="size-5 shrink-0 text-highlight-ink"
                aria-hidden="true"
            />
            <p class="min-w-0 flex-1 text-sm font-bold">
                ¡Hay novedades en la sesión!
            </p>
            <button
                type="button"
                class="min-h-11 shrink-0 rounded-xl bg-highlight px-4 text-sm font-black text-hero-deep"
                @click="openLatest"
            >
                Ver ahora
            </button>
        </div>
    </Transition>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    /* Solo escala y opacidad: el móvil lo anima sin repintar en cada
       fotograma (una sombra animada sí obliga a repintar). */
    .journey-pulse::after {
        content: '';
        position: absolute;
        inset: 0;
        border-radius: inherit;
        border: 2px solid rgb(82 0 255 / 0.45);
        animation: journey-pulse 2.2s ease-out infinite;
    }
}

@keyframes journey-pulse {
    0% {
        opacity: 1;
        transform: scale(1);
    }
    70%,
    100% {
        opacity: 0;
        transform: scale(1.55);
    }
}
</style>
