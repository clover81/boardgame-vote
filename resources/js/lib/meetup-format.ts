import type { JourneyPhase } from '@/types/meetup-journey';
import type {
    MeetupAnswer,
    MeetupDetails,
    MeetupInvitation,
} from '@/types/meetups';

export const meetupTimeLabel = (time: string | null) =>
    time ? time.slice(0, 5) + ' h' : 'Hora por concretar';

export const meetupAnswerLabel = (answer: MeetupAnswer): string => {
    if (answer === null) return 'Pendiente';

    return {
        yes: 'Sí',
        no: 'No',
        maybe: 'Quizás',
    }[answer];
};

// Mensaje de WhatsApp para cada invitado según la fase de la quedada.
export const meetupWhatsappUrl = (
    meetup: MeetupDetails,
    guest: MeetupInvitation,
    phase: JourneyPhase,
): string => {
    if (!guest.share_url) return '';

    const currentYear = new Intl.DateTimeFormat('es-ES', {
        year: 'numeric',
        timeZone: 'Europe/Madrid',
    }).format(new Date());

    const formattedDate = new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        ...(meetup.starts_on.slice(0, 4) !== currentYear
            ? { year: 'numeric' as const }
            : {}),
        timeZone: 'UTC',
    }).format(new Date(meetup.starts_on + 'T12:00:00Z'));

    const date = formattedDate.charAt(0).toUpperCase() + formattedDate.slice(1);

    const shortTime = (time: string | null) =>
        time ? time.slice(0, 5) : 'Por concretar';

    const schedule = [
        `\u2600\uFE0F 1.\u00AA partida: ${shortTime(meetup.first_game_time)}`,
    ];

    if (meetup.has_second_game) {
        schedule.push(
            `\u{1F319} 2.\u00AA partida: ${shortTime(meetup.second_game_time)}`,
        );
    }

    if (meetup.has_dinner) {
        schedule.push(`\u{1F374} Cena: ${shortTime(meetup.dinner_time)}`);
    }

    const phaseLines: Record<Exclude<typeof phase, 'attendance'>, string> = {
        voting: `🗳️ ¡Ya puedes votar a qué jugamos en *${meetup.name}*!`,
        result: `🏆 ¡Ya tenemos juego para *${meetup.name}*! Mira el resultado:`,
        play: `🎲 Ya está registrada la partida de *${meetup.name}*. ¡Mira quién ganó!`,
    };

    const message =
        phase === 'attendance'
            ? [
                  `¡Hola, ${guest.display_name}!`,
                  `*${meetup.name}*`,
                  date,
                  '',
                  ...schedule,
                  '',
                  guest.responded_at
                      ? 'Consulta o actualiza tu asistencia aquí:'
                      : 'Confirma tu asistencia aquí:',
                  guest.share_url,
                  '',
                  'Guárdalo: con este mismo enlace votarás y verás el resultado.',
              ].join('\n')
            : [
                  `¡Hola, ${guest.display_name}!`,
                  phaseLines[phase],
                  guest.share_url,
              ].join('\n');

    // Con teléfono guardado se abre directamente su chat; sin él, WhatsApp
    // deja elegir el contacto.
    const chat = guest.whatsapp_phone ? guest.whatsapp_phone : '';

    return `https://wa.me/${chat}?text=${encodeURIComponent(message)}`;
};
