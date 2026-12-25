<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Dices } from '@lucide/vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { meetupTimeLabel } from '@/lib/meetup-format';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import type { MeetupDetails, MeetupPollCardData } from '@/types/meetups';

defineProps<{
    activity: MeetupPollCardData;
    meetup: MeetupDetails;
}>();

const pollStatusLabel: Record<string, string> = {
    draft: 'Borrador',
    open: 'Abierta',
    closed: 'Cerrada',
};
</script>

<template>
    <article
        class="premium-card flex min-w-0 flex-col gap-2 rounded-xl p-3 sm:p-4"
    >
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <div
                class="premium-pill flex size-9 shrink-0 items-center justify-center rounded-lg"
            >
                <component
                    :is="activity.icon"
                    class="size-5"
                    aria-hidden="true"
                />
            </div>
            <!-- Ancho base en rem: con letra grande, la etiqueta baja de línea
                 en vez de montarse sobre el título. -->
            <div class="min-w-0 flex-1 basis-28">
                <h3 class="premium-heading text-sm font-black sm:text-base">
                    {{ activity.label }}
                </h3>
                <p class="premium-metadata text-xs">
                    {{ meetupTimeLabel(activity.time) }}
                </p>
            </div>
            <span
                class="rounded-full px-2 py-1 text-xs font-bold tabular-nums"
                :class="
                    activity.confirmed.length ? 'premium-ideal' : 'premium-pill'
                "
            >
                {{ activity.confirmed.length }}
                {{
                    activity.confirmed.length === 1
                        ? 'confirmado'
                        : 'confirmados'
                }}
            </span>
        </div>

        <div v-if="activity.confirmed.length" class="flex flex-wrap gap-1.5">
            <span
                v-for="guest in activity.confirmed"
                :key="guest.id"
                class="premium-pill inline-flex max-w-full min-w-0 flex-wrap items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
            >
                <MeepleIcon
                    :class="[
                        'size-4 shrink-0',
                        playerMeepleColor(guest.display_name, guest.color),
                    ]"
                    aria-hidden="true"
                />
                <span
                    :class="[
                        'min-w-0 wrap-anywhere',
                        playerNameColor(guest.display_name, guest.color),
                    ]"
                    >{{ guest.display_name }}</span
                >
                <span
                    v-if="!guest.available_for_poll"
                    class="rounded-full bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                    >No disponible</span
                >
            </span>
        </div>
        <p v-else class="premium-metadata text-xs">
            Sin asistentes confirmados.
        </p>

        <p
            v-if="activity.confirmed.length !== activity.available"
            class="premium-metadata text-xs leading-5"
        >
            {{ activity.available }} disponibles para votar. No se
            preseleccionan jugadores inactivos o eliminados.
        </p>

        <details
            v-if="activity.proposals.length"
            class="premium-panel min-w-0 rounded-lg px-2.5"
        >
            <summary
                class="premium-heading min-h-11 cursor-pointer py-3 text-xs font-bold sm:text-sm"
            >
                {{ activity.proposals.length }}
                {{
                    activity.proposals.length === 1
                        ? 'juego propuesto'
                        : 'juegos propuestos'
                }}
            </summary>
            <ul class="space-y-2 pb-3">
                <li
                    v-for="game in activity.proposals"
                    :key="game.id"
                    class="premium-divider border-t pt-2"
                >
                    <p class="premium-heading text-sm font-bold wrap-anywhere">
                        {{ game.name }}
                    </p>
                    <p class="premium-metadata text-xs wrap-anywhere">
                        Propuesto por
                        {{ game.proposers.join(', ') }}
                    </p>
                </li>
            </ul>
            <Link
                v-if="activity.reviewProposalsUrl"
                :href="activity.reviewProposalsUrl"
                class="premium-outline mb-2 flex min-h-11 items-center justify-center rounded-lg px-2 text-center text-xs font-bold"
            >
                Revisar propuestas en la votación
            </Link>
        </details>
        <p
            v-else-if="meetup.status === 'open' || meetup.status === 'closed'"
            class="premium-metadata text-xs"
        >
            Sin juegos propuestos.
        </p>

        <template v-if="activity.poll">
            <div
                class="premium-divider flex flex-wrap items-center justify-between gap-1.5 border-t pt-2"
            >
                <span
                    class="premium-metadata min-w-0 text-xs font-semibold wrap-anywhere"
                    >{{ activity.poll.name }}</span
                >
                <span
                    class="meetup-status shrink-0 rounded-full px-2 py-1 text-xs font-bold"
                    :data-status="activity.poll.status"
                >
                    {{
                        pollStatusLabel[activity.poll.status] ??
                        activity.poll.status
                    }}
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <p
                    v-if="activity.poll.voted_count != null"
                    class="premium-metadata text-xs font-semibold"
                >
                    {{ activity.poll.voted_count }}&nbsp;de
                    {{ activity.poll.participants_count }}&nbsp;han votado
                </p>
                <p v-else class="premium-metadata text-xs">
                    {{ activity.poll.participants_count }}&nbsp;participantes en
                    la votación
                </p>
                <span
                    v-if="activity.poll.has_registered_play"
                    class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-bold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                >
                    Partida registrada
                </span>
            </div>
            <details
                v-if="
                    activity.hasDifferences && activity.poll.status !== 'closed'
                "
                class="rounded-lg border border-amber-200 bg-amber-50 px-2.5 dark:border-amber-900 dark:bg-amber-950/30"
            >
                <summary
                    class="min-h-11 cursor-pointer py-3 text-xs font-bold text-amber-900 dark:text-amber-200"
                >
                    Revisar diferencias de asistencia
                </summary>
                <div
                    class="space-y-2 pb-3 text-xs leading-5 text-amber-900 dark:text-amber-200"
                >
                    <p
                        v-if="activity.poll.confirmed_not_in_poll.length"
                        class="wrap-anywhere"
                    >
                        <strong
                            >Confirmados disponibles que no están en la
                            votación:</strong
                        >
                        {{ activity.poll.confirmed_not_in_poll.join(', ') }}.
                    </p>
                    <p
                        v-if="activity.poll.poll_not_confirmed.length"
                        class="wrap-anywhere"
                    >
                        <strong
                            >Participantes sin confirmación disponible
                            actual:</strong
                        >
                        {{ activity.poll.poll_not_confirmed.join(', ') }}.
                    </p>
                    <p>
                        Puede deberse a cambios de asistencia o a una selección
                        manual. Quien confirma con la votación ya abierta entra
                        en ella solo; el resto se ajusta desde la votación.
                    </p>
                </div>
            </details>
            <div class="flex flex-wrap gap-2">
                <Link
                    :href="`/polls/${activity.poll.id}?from=meetup`"
                    class="premium-outline flex min-h-11 flex-1 basis-32 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                >
                    {{
                        activity.poll.status === 'closed'
                            ? 'Ver resultados'
                            : 'Ver votación'
                    }}
                </Link>
                <Link
                    v-if="
                        activity.poll.status === 'closed' &&
                        !activity.poll.has_registered_play
                    "
                    :href="`/polls/${activity.poll.id}/register-play?from=meetup`"
                    class="premium-primary flex min-h-11 flex-1 basis-32 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                >
                    Registrar partida
                </Link>
            </div>
        </template>
        <template v-else-if="meetup.can_edit">
            <p
                v-if="activity.available < 2"
                class="text-xs leading-5 text-amber-800 dark:text-amber-200"
            >
                Necesitas al menos dos jugadores. Puedes añadirlos manualmente.
            </p>
            <Link
                :href="`/polls/create?meetup_id=${meetup.id}&meetup_slot=${activity.slot}&propuestas=1${activity.available >= 2 ? '#poll-candidates' : '#poll-players'}`"
                class="premium-primary flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                :aria-label="
                    meetup.has_second_game
                        ? `Preparar votación de la ${activity.slot === 1 ? 'primera' : 'segunda'} partida`
                        : undefined
                "
            >
                <Dices class="size-4 shrink-0" aria-hidden="true" />
                Preparar votación
            </Link>
        </template>
        <p v-else class="premium-metadata text-xs">
            No se pueden preparar nuevas votaciones para esta sesión.
        </p>
    </article>
</template>
