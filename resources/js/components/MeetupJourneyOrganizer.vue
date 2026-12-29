<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, Check, Copy, Route, Share2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import { meetupNextStep } from '@/lib/meetup-next-step';
import { meetupPlaysLabel } from '@/lib/meetup-status';
import type { NextStepPoll } from '@/lib/meetup-next-step';
import type { MeetupJourney as Journey } from '@/types/meetup-journey';

const props = defineProps<{
    journey: Journey;
    meetup: {
        id: number;
        name: string;
        status: string;
        has_second_game: boolean;
        skip_voting: boolean;
        can_edit: boolean;
        can_change_voting_mode: boolean;
        has_passed?: boolean;
        has_manual_plays?: boolean;
        manual_plays?: { id: number; game: string }[];
    };
    polls: NextStepPoll[];
}>();

// Completada: ya no hay siguiente paso, sino un resumen con las partidas
// registradas de verdad frente a las previstas.
const playsSummary = computed(() =>
    props.journey.completed
        ? meetupPlaysLabel(
              props.meetup.has_second_game ? 2 : 1,
              props.journey.played_count ?? 0,
              props.journey.resolved_slots ?? null,
              { past: true, cancelled: false },
          )
        : null,
);

const nextStep = computed(() =>
    meetupNextStep(props.meetup, props.polls, props.journey),
);

/*
|--------------------------------------------------------------------------
| Aviso para el grupo
|--------------------------------------------------------------------------
*/

const groupMessage = computed(() => {
    const name = `*${props.meetup.name}*`;
    const reminder =
        'Abrid vuestro enlace personal de la sesión (el mismo de siempre).';

    const lines: Record<Journey['current'], string> = {
        attendance:
            props.meetup.status === 'cancelled'
                ? `❌ ${name} queda cancelada.`
                : `📅 ¿Os apuntáis a ${name}? Confirmad y proponed juegos.`,
        voting: `🗳️ ¡Ya podéis votar a qué jugamos en ${name}!`,
        result: `🏆 ¡Ya tenemos juego para ${name}! Mirad el resultado.`,
        play: `🎲 Ya está registrada la partida de ${name}. ¡Mirad quién ganó!`,
    };

    return `${lines[props.journey.current]}\n${reminder}`;
});

const whatsappUrl = computed(
    () => 'https://wa.me/?text=' + encodeURIComponent(groupMessage.value),
);

const copyState = ref<'idle' | 'copied' | 'error'>('idle');

const copyMessage = async () => {
    try {
        await navigator.clipboard.writeText(groupMessage.value);
        copyState.value = 'copied';
    } catch {
        copyState.value = 'error';
    }
};

/*
|--------------------------------------------------------------------------
| Sesión sin votación
|--------------------------------------------------------------------------
*/

const votingForm = useForm({ skip_voting: props.meetup.skip_voting });

const hasActivePoll = computed(() =>
    props.polls.some((poll) => ['open', 'closed'].includes(poll.status)),
);

const toggleVoting = () => {
    if (votingForm.processing) return;

    votingForm.skip_voting = !props.meetup.skip_voting;
    votingForm.patch(`/meetups/${props.meetup.id}/voting`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <section
        aria-labelledby="journey-organizer-heading"
        class="premium-panel mt-4 rounded-2xl p-4 sm:p-6"
    >
        <h2
            id="journey-organizer-heading"
            class="premium-heading flex items-center gap-2 text-lg font-black"
        >
            <Route class="size-5 text-brand-ink" aria-hidden="true" />
            {{ playsSummary ? 'Resumen de la sesión' : 'Siguiente paso' }}
        </h2>
        <p class="premium-metadata mt-0.5 text-xs leading-5">
            <template v-if="playsSummary">
                <span class="font-bold" data-plays-summary>{{
                    playsSummary
                }}</span>
                · Tus invitados ven este resumen en su enlace personal.
            </template>
            <template v-else>
                Tus invitados ven esta misma fase en su enlace personal.
            </template>
        </p>

        <MeetupJourney :journey="journey" themed class="mt-3" />

        <div
            class="mt-3 rounded-xl border border-violet-200 bg-violet-50/70 p-3 dark:border-violet-900 dark:bg-violet-950/40"
        >
            <p class="text-sm font-semibold">{{ nextStep.text }}</p>
            <div
                v-if="nextStep.links"
                class="mt-2.5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap"
            >
                <Link
                    v-for="link in nextStep.links"
                    :key="link.href"
                    :href="link.href"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-brand px-3 py-2 text-center text-sm leading-tight font-bold text-white hover:bg-brand-hover sm:px-4"
                >
                    {{ link.label }}
                    <ArrowRight class="size-4 shrink-0" aria-hidden="true" />
                </Link>
            </div>
            <Link
                v-else-if="nextStep.href && nextStep.label"
                :href="nextStep.href"
                :method="nextStep.method ?? 'get'"
                :data="nextStep.data"
                :as="nextStep.method ? 'button' : 'a'"
                class="mt-2.5 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-2 text-sm font-bold text-white hover:bg-brand-hover sm:w-auto"
            >
                {{ nextStep.label }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </div>

        <!-- El aviso al grupo en una sola fila: WhatsApp y, al lado, copiar. -->
        <div v-if="meetup.status !== 'cancelled'" class="mt-3 flex gap-2">
            <a
                :href="whatsappUrl"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Avisar al grupo por WhatsApp"
                class="inline-flex min-h-11 min-w-0 grow items-center justify-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-3 text-sm font-bold text-emerald-900 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
            >
                <Share2 class="size-4 shrink-0" aria-hidden="true" />
                Avisar por WhatsApp
            </a>
            <button
                type="button"
                class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border hover:bg-muted"
                :aria-label="
                    copyState === 'copied'
                        ? 'Aviso copiado'
                        : 'Copiar aviso para el grupo'
                "
                title="Copiar aviso"
                @click="copyMessage"
            >
                <Check
                    v-if="copyState === 'copied'"
                    class="size-5 text-emerald-700 dark:text-emerald-300"
                    aria-hidden="true"
                />
                <Copy v-else class="size-5" aria-hidden="true" />
            </button>
        </div>
        <p
            role="status"
            class="premium-metadata text-xs empty:hidden"
            :class="copyState === 'idle' ? '' : 'mt-1.5'"
        >
            {{
                copyState === 'copied'
                    ? 'Aviso copiado: pégalo en el grupo.'
                    : copyState === 'error'
                      ? 'No se pudo copiar el aviso.'
                      : ''
            }}
        </p>

        <!-- Con una votación ya en marcha o cerrada no se puede quitar: ni se muestra. -->
        <!-- Ajuste poco habitual: plegado, salvo si ya está activo. -->
        <details
            v-if="
                meetup.status !== 'cancelled' &&
                (meetup.skip_voting || !hasActivePoll)
            "
            :open="meetup.skip_voting"
            class="premium-divider mt-3 border-t pt-1"
        >
            <summary
                class="premium-metadata flex min-h-11 cursor-pointer items-center text-sm font-semibold"
            >
                {{
                    meetup.skip_voting
                        ? 'Sesión sin votación'
                        : '¿Sin votación? Elige tú los juegos'
                }}
            </summary>
            <label class="mt-1 flex items-start gap-3 rounded-xl border p-3">
                <input
                    type="checkbox"
                    class="mt-0.5 size-5 shrink-0 accent-brand"
                    :checked="meetup.skip_voting"
                    :disabled="votingForm.processing || meetup.has_manual_plays"
                    :aria-describedby="
                        meetup.has_manual_plays
                            ? 'skip-voting-locked'
                            : undefined
                    "
                    @change="toggleVoting"
                />
                <span class="min-w-0">
                    <span class="block text-sm font-bold">
                        Esta sesión no tendrá votación
                    </span>
                    <span class="premium-metadata block text-xs leading-5">
                        Tú eliges los juegos: los invitados pasan de la
                        asistencia directamente a la partida.
                    </span>
                    <span
                        v-if="meetup.has_manual_plays"
                        id="skip-voting-locked"
                        class="mt-1 block text-xs font-semibold text-orange-800 dark:text-orange-300"
                    >
                        Esta sesión tiene partidas registradas. Para volver a
                        activar la votación, edítalas y desvincúlalas de la
                        sesión. Se conservarán en tu historial.
                        <span
                            v-if="meetup.manual_plays?.length"
                            class="mt-1 flex flex-wrap gap-x-3 gap-y-1"
                        >
                            <Link
                                v-for="play in meetup.manual_plays"
                                :key="play.id"
                                :href="`/plays/${play.id}/edit`"
                                class="underline underline-offset-2"
                            >
                                Editar {{ play.game }}
                            </Link>
                        </span>
                    </span>
                    <span
                        v-else-if="votingForm.errors.skip_voting"
                        role="alert"
                        class="mt-1 block text-xs font-semibold text-red-700"
                    >
                        {{ votingForm.errors.skip_voting }}
                    </span>
                </span>
            </label>
        </details>
    </section>
</template>
