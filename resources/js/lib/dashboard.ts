import { slotName, slotNameLower } from './session-slots';
import type { MeetupJourney } from '../types/meetup-journey';

/*
|--------------------------------------------------------------------------
| Fechas (al mediodía, para que el huso horario no cambie el día)
|--------------------------------------------------------------------------
*/

const asDate = (date: string) => new Date(`${date}T12:00:00`);

export const longDashboardDate = (date: string): string =>
    new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(asDate(date));

export const shortDashboardDate = (date: string): string =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
    }).format(asDate(date));

export const dashboardDayTile = (date: string) => ({
    day: asDate(date).getDate(),
    month: new Intl.DateTimeFormat('es-ES', { month: 'short' })
        .format(asDate(date))
        .replace('.', ''),
});

export const daysUntil = (date: string, today: string): number =>
    Math.round((asDate(date).getTime() - asDate(today).getTime()) / 86_400_000);

export const whenLabel = (date: string, today: string): string => {
    const days = daysUntil(date, today);

    if (days === -1) return 'Ayer';
    if (days < 0) return `Hace ${-days} días`;
    if (days === 0) return 'Hoy';
    if (days === 1) return 'Mañana';
    if (days < 7) return `En ${days} días`;

    return `El ${shortDashboardDate(date)}`;
};

/*
|--------------------------------------------------------------------------
| Próxima sesión
|--------------------------------------------------------------------------
*/

export const currentJourneyPhase = (journey: MeetupJourney | null) => {
    const steps = journey?.steps ?? [];
    const index = steps.findIndex((step) => step.status === 'current');

    if (index === -1) return null;

    const next = steps
        .slice(index + 1)
        .find((step) => step.status !== 'skipped');

    return {
        index: index + 1,
        total: steps.length,
        label: steps[index].label,
        next: next?.label.toLowerCase() ?? null,
    };
};

const percent = (done: number, total: number) =>
    total ? Math.round((done / total) * 100) : 0;

export interface MeetupProgressRow {
    key: string;
    voting: boolean;
    label: string;
    rate: number;
    aria: string;
}

/**
 * Barras de progreso de la próxima sesión: en plena votación importa
 * quién ha votado en cada juego (por separado, sin sumar), y antes, quién
 * ha respondido a la asistencia.
 */
export const meetupProgressRows = (meetup: {
    invitations_count: number;
    responded_count: number;
    vote_progress?: { slot: number; voted: number; total: number }[];
}): MeetupProgressRow[] => {
    const votes = meetup.vote_progress ?? [];

    if (votes.length) {
        return votes.map((game) => ({
            key: `vote-${game.slot}`,
            voting: true,
            label: `${votes.length > 1 ? `${slotName(game.slot)}: ` : ''}${game.voted}/${game.total} han votado`,
            rate: percent(game.voted, game.total),
            aria: `Votos recibidos${votes.length > 1 ? ` de la ${slotNameLower(game.slot)}` : ''}`,
        }));
    }

    if (meetup.invitations_count === 0) return [];

    return [
        {
            key: 'attendance',
            voting: false,
            label: `${meetup.responded_count}/${meetup.invitations_count} han respondido`,
            rate: percent(meetup.responded_count, meetup.invitations_count),
            aria: 'Respuestas recibidas',
        },
    ];
};

/*
|--------------------------------------------------------------------------
| Jugadores
|--------------------------------------------------------------------------
*/

/** Inicial del nombre, o del nombre y el apellido si los hay ("MF"). */
const twoLetters = (name: string): string => {
    const words = name
        .trim()
        .split(/[\s-]+/)
        .filter(Boolean);
    const first = (words[0] ?? '?').charAt(0).toLocaleUpperCase('es');

    return words.length > 1
        ? first + words[1].charAt(0).toLocaleUpperCase('es')
        : first + (words[0] ?? '').charAt(1).toLocaleLowerCase('es');
};

/**
 * Inicial de cada jugador en los círculos. Si otro jugador de la misma
 * partida empieza por la misma letra, se usan dos para distinguirlos.
 */
export const playerInitials = (
    players: { name: string }[],
    name: string,
): string => {
    const first = name.trim().charAt(0).toLocaleUpperCase('es');
    const repeated = players.some(
        (other) =>
            other.name !== name &&
            other.name.trim().charAt(0).toLocaleUpperCase('es') === first,
    );

    return repeated ? twoLetters(name) : first;
};
