<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    Sun,
    Moon,
    Utensils,
    Pencil,
    CalendarPlus,
    ChevronDown,
    Download,
} from '@lucide/vue';
import { meetupTimeLabel } from '@/lib/meetup-format';
import type { MeetupDetails, MeetupInvitation } from '@/types/meetups';

const props = defineProps<{
    meetup: MeetupDetails;
    invitations: MeetupInvitation[];
}>();

const calendarOpen = ref(false);

const guestsWithEmail = computed(
    () =>
        props.invitations.filter(
            (guest) => guest.email_alerts || guest.push_alerts,
        ).length,
);
</script>

<template>
    <section
        class="premium-panel mt-3 rounded-2xl p-4 sm:p-6"
        aria-label="Detalles de la sesión"
    >
        <!-- Los horarios en una fila que se parte si no cabe. -->
        <ul class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
            <li class="flex items-center gap-1.5">
                <Sun
                    class="size-4 shrink-0 text-amber-500"
                    aria-hidden="true"
                />
                <span>
                    Primera partida
                    <strong class="font-bold">{{
                        meetupTimeLabel(meetup.first_game_time)
                    }}</strong>
                </span>
            </li>
            <li v-if="meetup.has_second_game" class="flex items-center gap-1.5">
                <Moon
                    class="size-4 shrink-0 text-violet-500"
                    aria-hidden="true"
                />
                <span>
                    Segunda partida
                    <strong class="font-bold">{{
                        meetupTimeLabel(meetup.second_game_time)
                    }}</strong>
                </span>
            </li>
            <li v-if="meetup.has_dinner" class="flex items-center gap-1.5">
                <Utensils
                    class="size-4 shrink-0 text-emerald-600"
                    aria-hidden="true"
                />
                <span>
                    Cena
                    <strong class="font-bold">{{
                        meetupTimeLabel(meetup.dinner_time)
                    }}</strong>
                </span>
            </li>
        </ul>

        <p
            v-if="meetup.description"
            class="premium-metadata mt-3 text-sm leading-6 wrap-anywhere whitespace-pre-line"
        >
            {{ meetup.description }}
        </p>

        <p
            v-if="meetup.response_deadline"
            class="premium-metadata mt-3 text-xs"
        >
            Plazo de confirmación · {{ meetup.response_deadline }}
            <template
                v-if="
                    meetup.status === 'open' &&
                    meetup.guest_notifications_available &&
                    guestsWithEmail > 0
                "
            >
                <br />
                {{
                    meetup.attendance_reminder_sent
                        ? 'Recordatorio enviado a quien no había respondido.'
                        : `4 h antes se recordará por correo a quien no haya respondido.`
                }}
            </template>
        </p>

        <p class="premium-metadata mt-2 text-xs" role="status">
            {{
                meetup.status === 'cancelled'
                    ? 'Avisos de respuestas suspendidos: sesión cancelada.'
                    : !meetup.notify_by_email
                      ? 'Avisos de respuestas desactivados para esta sesión.'
                      : meetup.response_push_available
                        ? 'Te avisaremos en el móvil cuando respondan.'
                        : !meetup.mail_notifications_available
                          ? 'Avisos por correo solicitados, pero el envío no está habilitado en el servidor.'
                          : 'Te avisaremos por correo cuando respondan.'
            }}
        </p>

        <!-- Editar y calendario en una fila: el calendario abre sus dos
             opciones solo al pulsarlo. -->
        <div
            v-if="meetup.can_edit || meetup.google_calendar_url"
            class="premium-divider mt-3 grid grid-cols-2 gap-2 border-t pt-3"
        >
            <Link
                v-if="meetup.can_edit"
                :href="`/meetups/${meetup.id}/edit`"
                class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2 text-sm font-bold"
                :class="meetup.google_calendar_url ? '' : 'col-span-2'"
            >
                <Pencil class="size-4 shrink-0" aria-hidden="true" />
                Editar sesión
            </Link>
            <button
                v-if="meetup.google_calendar_url"
                type="button"
                class="premium-outline flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-2 py-2 text-sm font-bold"
                :class="meetup.can_edit ? '' : 'col-span-2'"
                aria-controls="meetup-calendar-options"
                :aria-expanded="calendarOpen"
                @click="calendarOpen = !calendarOpen"
            >
                <CalendarPlus class="size-4 shrink-0" aria-hidden="true" />
                Calendario
                <ChevronDown
                    class="size-4 shrink-0 transition-transform"
                    :class="calendarOpen ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
            <div
                v-if="meetup.google_calendar_url"
                v-show="calendarOpen"
                id="meetup-calendar-options"
                class="col-span-2 grid gap-2 sm:grid-cols-2"
            >
                <a
                    :href="meetup.google_calendar_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2 text-center text-sm leading-tight font-bold"
                >
                    <CalendarPlus class="size-4 shrink-0" aria-hidden="true" />
                    Añadir a Google Calendar
                </a>
                <a
                    :href="`/meetups/${meetup.id}/calendar`"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2 text-center text-sm leading-tight font-bold"
                >
                    <Download class="size-4 shrink-0" aria-hidden="true" />
                    Descargar para otros calendarios
                </a>
            </div>
        </div>
    </section>
</template>
