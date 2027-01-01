<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CalendarCheck, Clock, Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import type { AvailabilityOption } from '@/components/availability/AvailabilityOptionCard.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import { durationLabel, peopleLabel } from '@/lib/availability';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';

interface Participant {
    id: number;
    name: string;
    color: string | null;
    player_id: number | null;
    is_organizer: boolean;
    responded: boolean;
    unavailable: boolean;
    can_invite: boolean;
}

const props = defineProps<{
    poll: {
        id: number;
        name: string;
        total: number;
        description: string | null;
    };
    option: Required<AvailabilityOption>;
    participants: Participant[];
}>();

/* Quién estaba disponible para esta opción: de ahí salen los grupos. */
const stateOf = (
    participant: Participant,
): 'yes' | 'maybe' | 'no' | 'pending' =>
    props.option.yes.includes(participant.id)
        ? 'yes'
        : props.option.maybe.includes(participant.id)
          ? 'maybe'
          : props.option.pending.includes(participant.id)
            ? 'pending'
            : 'no';

const groups = computed(() =>
    (
        [
            {
                key: 'yes',
                title: 'Podían',
                hint: 'Marcaron que podían en todo el horario.',
            },
            {
                key: 'maybe',
                title: 'Quizá',
                hint: 'Marcaron «quizá» en parte o en todo.',
            },
            {
                key: 'no',
                title: 'No podían',
                hint: 'Respondieron, pero no a esas horas.',
            },
            {
                key: 'pending',
                title: 'Sin responder',
                hint: 'No llegaron a marcar nada.',
            },
        ] as const
    )
        .map((group) => ({
            ...group,
            people: props.participants.filter(
                (participant) => stateOf(participant) === group.key,
            ),
        }))
        .filter((group) => group.people.length > 0),
);

const invitable = computed(() =>
    props.participants.filter((participant) => participant.can_invite),
);
const form = useForm({
    // La opción revisada: el servidor comprueba que sigue igual al crear.
    option: props.option.key,
    name: props.poll.name,
    // Se invita a todos: la asistencia se confirma después, al abrir la sesión.
    player_ids: invitable.value.map(
        (participant) => participant.player_id as number,
    ),
});

function toggle(participant: Participant) {
    if (!participant.can_invite || participant.player_id === null) return;
    const id = participant.player_id;
    form.player_ids = form.player_ids.includes(id)
        ? form.player_ids.filter((value) => value !== id)
        : [...form.player_ids, id];
}

function onlyAvailable() {
    form.player_ids = invitable.value
        .filter((participant) =>
            ['yes', 'maybe'].includes(stateOf(participant)),
        )
        .map((participant) => participant.player_id as number);
}

const connectionError = ref('');

function submit() {
    if (form.processing || form.player_ids.length === 0) return;
    connectionError.value = '';
    form.post(`/availability/${props.poll.id}/convert`, {
        preserveScroll: 'errors',
        onNetworkError: () => {
            connectionError.value =
                'No hemos podido confirmar la creación. Vuelve a la consulta antes de intentarlo de nuevo: nunca se crea dos veces.';
            return false;
        },
    });
}
</script>

<template>
    <Head title="Crear la sesión" />

    <div
        class="clover-premium meetup-premium availability mx-auto box-border w-full max-w-3xl min-w-0 px-4 py-4 sm:px-6 sm:py-6"
    >
        <Link
            data-back-link
            :href="`/availability/${poll.id}`"
            class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
            >← Consulta</Link
        >

        <PhotoHero
            class="mt-3"
            title="Crear la sesión"
            :subtitle="`${option.day_label} · ${option.time_label}`"
            kicker="Fecha elegida"
            :icon="CalendarCheck"
        />

        <form class="mt-4 space-y-3" @submit.prevent="submit">
            <section
                class="av-best rounded-2xl p-3 sm:p-5"
                aria-labelledby="chosen"
            >
                <h2 id="chosen" class="premium-heading text-lg font-black">
                    {{ option.day_label }}
                </h2>
                <p
                    class="premium-heading flex flex-wrap items-center gap-x-3 text-base font-bold"
                >
                    <span class="tabular-nums">{{ option.time_label }}</span>
                    <span
                        class="premium-metadata inline-flex items-center gap-1 text-sm font-semibold"
                        ><Clock class="size-4" aria-hidden="true" />{{
                            durationLabel(option.duration_minutes)
                        }}
                        juntos</span
                    >
                </p>
                <p class="mt-1 text-sm font-bold">
                    {{ peopleLabel(option.yes_count, option.maybe_count) }}
                    <span class="premium-metadata font-semibold"
                        >de {{ poll.total }}</span
                    >
                </p>
                <label class="mt-3 block text-sm font-semibold">
                    Nombre de la sesión
                    <input
                        v-model="form.name"
                        required
                        maxlength="150"
                        class="premium-control mt-1 min-h-11 w-full rounded-xl px-3 py-2"
                    />
                </label>
                <p class="premium-metadata mt-2 text-xs">
                    La sesión empieza a las
                    {{ option.time_label.split('–')[0] }}. Podrás añadir la
                    segunda partida y la cena al revisarla.
                </p>
            </section>

            <section
                class="premium-panel rounded-2xl p-3 sm:p-5"
                aria-labelledby="invitees"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2
                        id="invitees"
                        class="premium-heading text-lg font-black"
                    >
                        Invitados
                    </h2>
                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        @click="onlyAvailable"
                    >
                        Solo quienes podían o quizá
                    </button>
                </div>
                <p class="premium-metadata mt-1 text-sm">
                    Se invita a todos por defecto: la disponibilidad no es
                    asistencia.
                </p>

                <div v-for="group in groups" :key="group.key" class="mt-4">
                    <h3
                        class="flex items-center gap-2 text-xs font-black tracking-wide uppercase"
                    >
                        <span
                            class="av-dot inline-block size-3 rounded-full"
                            :data-state="group.key"
                            aria-hidden="true"
                        />{{ group.title }} · {{ group.people.length }}
                    </h3>
                    <p class="premium-metadata text-xs">{{ group.hint }}</p>
                    <div class="mt-2 grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <button
                            v-for="participant in group.people"
                            :key="participant.id"
                            type="button"
                            :aria-pressed="
                                participant.player_id !== null &&
                                form.player_ids.includes(participant.player_id)
                            "
                            :disabled="!participant.can_invite"
                            class="meetup-choice flex min-h-11 min-w-0 items-center gap-1.5 rounded-xl p-2 text-left"
                            :data-invitee="participant.id"
                            @click="toggle(participant)"
                        >
                            <MeepleIcon
                                :class="[
                                    'size-5 shrink-0',
                                    playerMeepleColor(
                                        participant.name,
                                        participant.color,
                                    ),
                                ]"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    :class="[
                                        'block text-sm font-bold wrap-anywhere',
                                        playerNameColor(
                                            participant.name,
                                            participant.color,
                                        ),
                                    ]"
                                    >{{ participant.name
                                    }}{{
                                        participant.is_organizer ? ' (tú)' : ''
                                    }}</span
                                >
                                <span
                                    v-if="!participant.can_invite"
                                    class="premium-metadata block text-xs"
                                    >{{
                                        participant.is_organizer &&
                                        participant.player_id === null
                                            ? 'Eres quien organiza'
                                            : 'Jugador desactivado'
                                    }}</span
                                >
                            </span>
                            <span
                                v-if="participant.can_invite"
                                aria-hidden="true"
                                class="meetup-choice-check flex size-4 shrink-0 items-center justify-center rounded-full text-[10px] font-black"
                                :class="
                                    participant.player_id !== null &&
                                    form.player_ids.includes(
                                        participant.player_id,
                                    )
                                        ? 'opacity-100'
                                        : 'opacity-0'
                                "
                                >✓</span
                            >
                        </button>
                    </div>
                </div>
            </section>

            <p
                class="premium-pill flex items-start gap-2 rounded-2xl px-4 py-3 text-sm font-semibold"
            >
                <Info class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                Se crea como borrador con esta fecha. Revísala y ábrela:
                entonces cada invitado recibe su invitación y confirma si va.
            </p>

            <AlertError
                v-if="form.hasErrors || connectionError"
                title="No se ha podido crear la sesión"
                :errors="[
                    ...Object.values(form.errors),
                    ...(connectionError ? [connectionError] : []),
                ]"
            />

            <div
                class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
            >
                <button
                    type="submit"
                    data-convert
                    :disabled="form.processing || form.player_ids.length === 0"
                    class="premium-primary min-h-12 w-full rounded-xl px-5 py-3 font-black disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {{
                        form.processing
                            ? 'Creando…'
                            : `Crear sesión en borrador con ${form.player_ids.length} ${form.player_ids.length === 1 ? 'invitado' : 'invitados'}`
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
