<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, Copy, Route, Share2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import type { MeetupJourney as Journey } from '@/types/meetup-journey';

interface MeetupPoll {
    id: number;
    status: string;
    meetup_slot: number;
    has_registered_play: boolean;
}

const props = defineProps<{
    journey: Journey;
    meetup: {
        id: number;
        name: string;
        status: string;
        has_second_game: boolean;
        skip_voting: boolean;
        can_edit: boolean;
    };
    polls: MeetupPoll[];
}>();

const slots = computed(() => (props.meetup.has_second_game ? [1, 2] : [1]));
const pollFor = (slot: number) =>
    props.polls.find((poll) => poll.meetup_slot === slot);
const gameLabel = (slot: number) =>
    props.meetup.has_second_game ? ` del juego ${slot}` : '';

const status = (key: Journey['current']) =>
    props.journey.steps.find((step) => step.key === key)?.status;

/*
|--------------------------------------------------------------------------
| Siguiente paso del organizador
|--------------------------------------------------------------------------
*/

const nextStep = computed<{
    text: string;
    label?: string;
    href?: string;
}>(() => {
    if (props.meetup.status === 'cancelled') {
        return { text: 'La quedada está cancelada.' };
    }

    if (props.meetup.skip_voting) {
        return status('play') === 'done'
            ? { text: '¡Quedada completada! Los invitados ya ven la partida.' }
            : {
                  text: 'Sin votación: cuando juguéis, registra la partida de ese día y aparecerá en el enlace de todos.',
                  label: 'Registrar partida',
                  href: '/plays/create',
              };
    }

    for (const slot of slots.value) {
        const poll = pollFor(slot);

        if (poll?.status === 'open') {
            return {
                text: `Votación${gameLabel(slot)} abierta. Ciérrala cuando hayan votado y todos verán el resultado.`,
                label: 'Ver votación',
                href: `/polls/${poll.id}?from=meetup`,
            };
        }
    }

    for (const slot of slots.value) {
        const poll = pollFor(slot);

        if (!poll) {
            if (status('attendance') === 'current') {
                return {
                    text: 'Los invitados están confirmando y proponiendo juegos. Cuando quieras, prepara la votación revisando sus sugerencias.',
                    label: 'Ver sugerencias y preparar votación',
                    href: props.meetup.can_edit
                        ? `/polls/create?meetup_id=${props.meetup.id}&meetup_slot=${slot}&propuestas=1#poll-candidates`
                        : undefined,
                };
            }

            return {
                text: `Siguiente paso: preparar la votación${gameLabel(slot)}. Verás las sugerencias de cada invitado y tú decides los juegos.`,
                label: 'Preparar votación',
                href: `/polls/create?meetup_id=${props.meetup.id}&meetup_slot=${slot}&propuestas=1#poll-candidates`,
            };
        }

        if (poll.status === 'draft') {
            return {
                text: `La votación${gameLabel(slot)} está en borrador. Ábrela y aparecerá en el enlace de cada invitado.`,
                label: 'Revisar y abrir votación',
                href: `/polls/${poll.id}?from=meetup&propuestas=1#candidatos`,
            };
        }

        if (poll.status === 'closed' && !poll.has_registered_play) {
            return {
                text: `Ya hay juego elegido${gameLabel(slot)}. Después de jugar, registra la partida para cerrar el recorrido.`,
                label: 'Registrar partida',
                href: `/polls/${poll.id}/register-play`,
            };
        }
    }

    return { text: '¡Quedada completada! Los invitados ya ven cómo fue.' };
});

/*
|--------------------------------------------------------------------------
| Aviso para el grupo
|--------------------------------------------------------------------------
*/

const groupMessage = computed(() => {
    const name = `*${props.meetup.name}*`;
    const reminder =
        'Abrid vuestro enlace personal de la quedada (el mismo de siempre).';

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
| Quedada sin votación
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
            <Route class="size-5 text-[#5200FF]" aria-hidden="true" />
            Lo que ven tus invitados
        </h2>
        <p class="premium-metadata mt-1 text-sm">
            Cada invitado usa un único enlace para toda la quedada. Las fases se
            desbloquean solas a medida que avanzas.
        </p>

        <MeetupJourney :journey="journey" class="mt-3" />

        <div
            class="mt-3 rounded-xl border border-violet-200 bg-violet-50/70 p-3 dark:border-violet-900 dark:bg-violet-950/40"
        >
            <p class="text-sm font-semibold">{{ nextStep.text }}</p>
            <Link
                v-if="nextStep.href && nextStep.label"
                :href="nextStep.href"
                class="mt-2.5 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#5200FF] px-4 py-2 text-sm font-bold text-white hover:bg-[#4200D0] sm:w-auto"
            >
                {{ nextStep.label }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </div>

        <div
            v-if="meetup.status !== 'cancelled'"
            class="mt-3 grid gap-2 sm:grid-cols-2"
        >
            <a
                :href="whatsappUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-3 text-sm font-bold text-emerald-900 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
            >
                <Share2 class="size-4" aria-hidden="true" />
                Avisar al grupo por WhatsApp
            </a>
            <button
                type="button"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 text-sm font-bold hover:bg-muted"
                @click="copyMessage"
            >
                <Copy class="size-4" aria-hidden="true" />
                {{
                    copyState === 'copied'
                        ? 'Mensaje copiado'
                        : copyState === 'error'
                          ? 'No se pudo copiar'
                          : 'Copiar aviso'
                }}
            </button>
        </div>

        <label
            v-if="meetup.status !== 'cancelled'"
            class="mt-4 flex items-start gap-3 rounded-xl border p-3"
            :class="{
                'opacity-60': hasActivePoll && !meetup.skip_voting,
            }"
        >
            <input
                type="checkbox"
                class="mt-0.5 size-5 shrink-0 accent-[#5200FF]"
                :checked="meetup.skip_voting"
                :disabled="
                    votingForm.processing ||
                    (hasActivePoll && !meetup.skip_voting)
                "
                @change="toggleVoting"
            />
            <span class="min-w-0">
                <span class="block text-sm font-bold">
                    Esta quedada no tendrá votación
                </span>
                <span class="premium-metadata block text-xs leading-5">
                    {{
                        hasActivePoll && !meetup.skip_voting
                            ? 'Ya hay una votación en marcha o cerrada.'
                            : 'Tú eliges los juegos: los invitados pasan de la asistencia directamente a la partida.'
                    }}
                </span>
                <span
                    v-if="votingForm.errors.skip_voting"
                    role="alert"
                    class="mt-1 block text-xs font-semibold text-red-700"
                >
                    {{ votingForm.errors.skip_voting }}
                </span>
            </span>
        </label>
    </section>
</template>
