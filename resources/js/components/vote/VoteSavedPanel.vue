<script setup lang="ts">
import { Clock, LoaderCircle, Trophy } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import PushOptIn from '@/components/PushOptIn.vue';
import { focusWasLost } from '@/lib/focus';
import { pushDescription } from '@/lib/push-copy';

const props = defineProps<{
    participantName: string;
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
    firstLabel: string | null;
    secondLabel: string | null;
    thirdLabel: string | null;
    pointsLabel: (position: 1 | 2 | 3) => string;
    push?: { public_key: string; url: string } | null;
    inMeetup: boolean;
    checkingResults: boolean;
    resultStatus: 'idle' | 'open' | 'error';
}>();

const emit = defineEmits<{
    refresh: [];
    edit: [];
}>();

const panel = ref<HTMLElement | null>(null);
const heading = ref<HTMLElement | null>(null);

defineExpose({ panel, heading });

// Mientras consulta, el botón se desactiva y el foco se pierde: al terminar
// (si la votación sigue abierta), devolverlo al botón, junto al aviso.
const refreshButton = ref<HTMLButtonElement | null>(null);

watch(
    () => props.checkingResults,
    async (checking, wasChecking) => {
        if (checking || !wasChecking) return;

        await nextTick();

        if (focusWasLost()) refreshButton.value?.focus({ preventScroll: true });
    },
);
</script>

<template>
    <section
        ref="panel"
        class="mx-auto max-w-3xl scroll-mt-6 rounded-3xl border border-lime-200 bg-white p-5 text-center shadow-sm sm:p-6"
    >
        <div
            class="mx-auto flex h-14 w-14 items-center justify-center rounded-full border border-lime-200 bg-lime-100"
        >
            <span class="text-3xl font-bold text-brand-ink" aria-hidden="true">
                ✓
            </span>
        </div>

        <h2 ref="heading" tabindex="-1" class="mt-5 text-2xl font-black">
            ¡Voto guardado!
        </h2>

        <p class="mt-2 wrap-anywhere text-zinc-500">
            Gracias,
            <strong> {{ participantName }} </strong>.
        </p>

        <p class="mt-3 text-sm text-zinc-600">
            {{
                needsSecondChoice
                    ? 'Tus preferencias están guardadas. Puedes modificarlas mientras la votación siga abierta.'
                    : 'Tu voto está guardado. Puedes modificarlo mientras la votación siga abierta.'
            }}
        </p>

        <div v-if="push" class="text-left">
            <PushOptIn
                :public-key="push.public_key"
                :url="push.url"
                :description="pushDescription('voting')"
            />
        </div>

        <!-- En una quedada su enlace ya es el de la invitación. -->
        <p
            v-if="!inMeetup"
            class="mt-4 rounded-xl bg-violet-50 px-3 py-2.5 text-sm text-violet-900"
        >
            Guarda esta página en favoritos para consultar los juegos y sus
            tutoriales cuando se cierre la votación. Este enlace es personal: no
            lo compartas.
        </p>

        <div
            class="mt-6 grid gap-3 text-left"
            :class="
                needsThirdChoice
                    ? 'sm:grid-cols-3'
                    : needsSecondChoice
                      ? 'sm:grid-cols-2'
                      : ''
            "
        >
            <div class="rounded-2xl bg-lime-50 p-4">
                <p class="text-xs font-black text-zinc-500 uppercase">
                    {{ needsSecondChoice ? 'Primera opción' : 'Mi voto' }}
                    · {{ pointsLabel(1) }}
                </p>

                <p class="mt-1 min-w-0 font-black wrap-anywhere">
                    {{ firstLabel }}
                </p>
            </div>

            <div v-if="needsSecondChoice" class="rounded-2xl bg-orange-50 p-4">
                <p class="text-xs font-black text-zinc-500 uppercase">
                    Segunda opción · {{ pointsLabel(2) }}
                </p>

                <p class="mt-1 min-w-0 font-black wrap-anywhere">
                    {{ secondLabel }}
                </p>
            </div>

            <div v-if="needsThirdChoice" class="rounded-2xl bg-sky-50 p-4">
                <p class="text-xs font-black text-zinc-500 uppercase">
                    Tercera opción · {{ pointsLabel(3) }}
                </p>
                <p class="mt-1 min-w-0 font-black wrap-anywhere">
                    {{ thirdLabel }}
                </p>
            </div>
        </div>

        <div class="mt-6 grid gap-3">
            <!-- En una quedada, la página cambia sola de fase y llega
                 la notificación: no hace falta comprobarlo a mano. -->
            <button
                v-if="!inMeetup"
                ref="refreshButton"
                type="button"
                class="vote-premium-primary flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-center font-bold text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait disabled:opacity-70"
                :disabled="checkingResults"
                :aria-busy="checkingResults"
                @click="emit('refresh')"
            >
                <LoaderCircle
                    v-if="checkingResults"
                    class="size-5 shrink-0 motion-safe:animate-spin"
                    aria-hidden="true"
                />
                <Trophy v-else class="size-5 shrink-0" aria-hidden="true" />
                {{
                    checkingResults
                        ? 'Consultando resultados…'
                        : 'Consultar resultados'
                }}
            </button>

            <div role="status" aria-live="polite" aria-atomic="true">
                <div
                    v-if="resultStatus === 'open'"
                    class="flex items-start gap-3 rounded-xl border border-orange-200 bg-orange-50 p-4 text-left text-orange-900"
                >
                    <Clock class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                    <div>
                        <p class="text-sm font-bold">
                            La votación sigue abierta
                        </p>
                        <p class="mt-1 text-sm leading-relaxed">
                            Tus votos están guardados. Podrás consultar los
                            resultados cuando se cierre la votación.
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="resultStatus === 'error'"
                    class="rounded-xl border border-red-200 bg-red-50 p-4 text-left text-sm text-red-800"
                >
                    <p class="font-bold">
                        No hemos podido consultar los resultados
                    </p>
                    <p class="mt-1 leading-relaxed">
                        Comprueba tu conexión y vuelve a intentarlo. Tus votos
                        no se han modificado.
                    </p>
                </div>
            </div>

            <a
                href="#session-games"
                class="vote-premium-outline flex min-h-12 items-center justify-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-3 text-center font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <YoutubeLogoIcon class="size-5 shrink-0" aria-hidden="true" />
                Ver juegos y tutoriales
            </a>

            <button
                type="button"
                class="vote-premium-outline rounded-xl border border-zinc-300 px-4 py-3 font-bold transition-[border-color,color,box-shadow] duration-200 hover:border-violet-500 hover:text-brand-ink focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none"
                :disabled="checkingResults"
                @click="emit('edit')"
            >
                {{
                    needsSecondChoice
                        ? 'Modificar mis votos'
                        : 'Modificar mi voto'
                }}
            </button>
        </div>
    </section>
</template>
