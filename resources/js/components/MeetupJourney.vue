<script setup lang="ts">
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
import type {
    JourneyPhase,
    JourneySlotState,
    JourneyStep,
    MeetupJourney,
} from '@/types/meetup-journey';

const props = withDefaults(
    defineProps<{
        journey: MeetupJourney;
        /** Intervalo de comprobación de fases nuevas (ms). */
        pollInterval?: number;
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

const statusLabels: Record<JourneyStep['status'], string> = {
    current: 'en curso',
    done: 'completada',
    locked: 'bloqueada',
    skipped: 'no habrá',
};

/*
|--------------------------------------------------------------------------
| Mensaje de la fase
|--------------------------------------------------------------------------
*/

const status = (phase: JourneyPhase) =>
    props.journey.steps.find((step) => step.key === phase)?.status;

const headline = computed(() => {
    const current = props.journey.current;

    if (current === 'play') {
        return '¡Partida registrada! Así fue la quedada.';
    }

    if (status('voting') === 'current') {
        return 'La votación está abierta.';
    }

    if (current === 'result') {
        return 'Ya hay juego elegido.';
    }

    if (status('voting') === 'skipped') {
        return status('attendance') === 'current'
            ? 'Confirma tu asistencia. Esta vez el organizador elige los juegos.'
            : 'Asistencia cerrada. El organizador ha elegido los juegos.';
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
        aria-label="Fases de la quedada"
        class="vote-premium-panel rounded-2xl border bg-white p-3 sm:p-4"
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
                    :class="
                        step.status === 'locked'
                            ? 'bg-zinc-200'
                            : 'bg-[#5200FF]/45'
                    "
                />

                <component
                    :is="step.url ? Link : 'div'"
                    :href="step.url ?? undefined"
                    preserve-scroll
                    class="group relative z-10 flex flex-col items-center gap-1.5 rounded-xl px-0.5 py-1 text-center outline-none focus-visible:ring-2 focus-visible:ring-[#5200FF]"
                    :aria-current="
                        journey.phase === step.key ? 'step' : undefined
                    "
                    :aria-label="`${step.label}: ${statusLabels[step.status]}`"
                >
                    <span
                        class="relative flex size-10 items-center justify-center rounded-full border-2 transition"
                        :class="{
                            'border-[#5200FF] bg-[#5200FF] text-[#CCFF00] shadow-md shadow-[#5200FF]/25':
                                step.status === 'current',
                            'border-[#5200FF] bg-violet-50 text-[#5200FF]':
                                step.status === 'done',
                            'border-zinc-200 bg-zinc-50 text-zinc-400':
                                step.status === 'locked',
                            'border-dashed border-zinc-300 bg-white text-zinc-400':
                                step.status === 'skipped',
                            'ring-4 ring-[#CCFF00]/80':
                                journey.phase === step.key,
                        }"
                    >
                        <Check
                            v-if="step.status === 'done'"
                            class="size-5"
                            :stroke-width="3"
                            aria-hidden="true"
                        />
                        <Lock
                            v-else-if="step.status === 'locked'"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <Redo2
                            v-else-if="step.status === 'skipped'"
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
                            v-if="step.status === 'current'"
                            aria-hidden="true"
                            class="journey-pulse absolute inset-0 rounded-full"
                        />
                    </span>

                    <span
                        class="max-w-full truncate text-[11px] leading-tight font-bold sm:text-xs"
                        :class="
                            journey.phase === step.key
                                ? 'text-[#5200FF]'
                                : step.status === 'locked' ||
                                    step.status === 'skipped'
                                  ? 'text-zinc-400'
                                  : 'text-zinc-700'
                        "
                    >
                        {{ step.label }}
                    </span>
                </component>
            </li>
        </ol>

        <p
            class="mt-2 border-t border-zinc-100 pt-2.5 text-center text-sm font-semibold text-zinc-700"
        >
            {{ headline }}
        </p>

        <!-- Turnos de juego cuando la quedada tiene dos partidas -->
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
                :class="
                    journey.slot === game.slot
                        ? 'border-[#5200FF] bg-[#5200FF] text-white'
                        : 'border-violet-200 bg-white text-[#5200FF] hover:bg-violet-50'
                "
                :aria-current="journey.slot === game.slot ? 'true' : undefined"
            >
                <span class="text-sm font-black">{{ game.label }}</span>
                <span
                    class="text-[11px] font-semibold"
                    :class="
                        journey.slot === game.slot
                            ? 'text-violet-100'
                            : 'text-zinc-500'
                    "
                >
                    {{ slotStateLabels[game.state] }}
                </span>
            </component>
        </div>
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
            class="fixed inset-x-3 bottom-4 z-50 mx-auto flex max-w-md items-center gap-3 rounded-2xl bg-[#190c30] p-3 pl-4 text-white shadow-2xl ring-1 ring-white/10"
        >
            <Sparkles
                class="size-5 shrink-0 text-[#CCFF00]"
                aria-hidden="true"
            />
            <p class="min-w-0 flex-1 text-sm font-bold">
                ¡Hay novedades en la quedada!
            </p>
            <button
                type="button"
                class="min-h-11 shrink-0 rounded-xl bg-[#CCFF00] px-4 text-sm font-black text-[#190c30]"
                @click="openLatest"
            >
                Ver ahora
            </button>
        </div>
    </Transition>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .journey-pulse {
        animation: journey-pulse 2.2s ease-out infinite;
        box-shadow: 0 0 0 0 rgb(82 0 255 / 0.45);
    }
}

@keyframes journey-pulse {
    0% {
        box-shadow: 0 0 0 0 rgb(82 0 255 / 0.45);
    }
    70% {
        box-shadow: 0 0 0 10px rgb(82 0 255 / 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgb(82 0 255 / 0);
    }
}
</style>
