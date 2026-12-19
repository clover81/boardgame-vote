<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    Sun,
    Moon,
    Utensils,
    Pencil,
    CalendarPlus,
    Download,
} from '@lucide/vue';
import { meetupTimeLabel } from '@/lib/meetup-format';
import type { MeetupDetails, MeetupInvitation } from '@/types/meetups';

const props = defineProps<{
    meetup: MeetupDetails;
    invitations: MeetupInvitation[];
}>();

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
        aria-label="Detalles de la quedada"
    >
        <div class="space-y-2 text-sm">
            <p class="flex items-center gap-2">
                <Sun class="size-5 text-amber-500" aria-hidden="true" />
                Primera partida ·
                {{ meetupTimeLabel(meetup.first_game_time) }}
            </p>
            <p v-if="meetup.has_second_game" class="flex items-center gap-2">
                <Moon class="size-5 text-violet-500" aria-hidden="true" />
                Segunda partida ·
                {{ meetupTimeLabel(meetup.second_game_time) }}
            </p>
            <p v-if="meetup.has_dinner" class="flex items-center gap-2">
                <Utensils class="size-5 text-emerald-600" aria-hidden="true" />
                Cena · {{ meetupTimeLabel(meetup.dinner_time) }}
            </p>
        </div>

        <p
            v-if="meetup.description"
            class="premium-metadata mt-4 text-sm leading-6 wrap-anywhere whitespace-pre-line"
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

        <p class="premium-metadata mt-3 text-xs" role="status">
            {{
                meetup.status === 'cancelled'
                    ? 'Avisos de respuestas suspendidos: quedada cancelada.'
                    : !meetup.notify_by_email
                      ? 'Avisos de respuestas desactivados para esta quedada.'
                      : meetup.response_push_available
                        ? 'Te avisaremos en el móvil cuando respondan.'
                        : !meetup.mail_notifications_available
                          ? 'Avisos por correo solicitados, pero el envío no está habilitado en el servidor.'
                          : 'Te avisaremos por correo cuando respondan.'
            }}
        </p>
    </section>

    <div v-if="meetup.can_edit" class="mt-3 grid">
        <Link
            :href="`/meetups/${meetup.id}/edit`"
            class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
        >
            <Pencil class="size-4 shrink-0" aria-hidden="true" />
            Editar quedada
        </Link>
    </div>

    <div v-if="meetup.google_calendar_url" class="mt-2 flex flex-wrap gap-2">
        <a
            :href="meetup.google_calendar_url"
            target="_blank"
            rel="noopener noreferrer"
            class="premium-outline flex min-h-11 min-w-0 grow basis-[8.5rem] items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-center text-sm leading-tight font-bold"
        >
            <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
            <span class="sm:hidden">Google Calendar</span
            ><span class="max-sm:hidden">Añadir a Google Calendar</span>
        </a>
        <a
            :href="`/meetups/${meetup.id}/calendar`"
            class="premium-outline flex min-h-11 min-w-0 grow basis-[8.5rem] items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-center text-sm leading-tight font-bold"
        >
            <Download class="size-5 shrink-0" aria-hidden="true" />
            <span class="sm:hidden">Otros calendarios</span
            ><span class="max-sm:hidden">Descargar para otros calendarios</span>
        </a>
    </div>
</template>
