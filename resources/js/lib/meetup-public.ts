import type { MeetupAnswer } from '@/types/meetup-public';

/*
|--------------------------------------------------------------------------
| Enlace personal de la quedada: textos sin estado
|--------------------------------------------------------------------------
*/

export const meetupAnswerChoices = [
    {
        value: 'yes' as MeetupAnswer,
        label: 'Sí',
        selectedClass: 'border-brand bg-violet-100 text-violet-900',
    },
    {
        value: 'no' as MeetupAnswer,
        label: 'No',
        selectedClass: 'border-red-300 bg-red-50 text-red-800',
    },
    {
        value: 'maybe' as MeetupAnswer,
        label: 'Quizás',
        selectedClass: 'border-amber-400 bg-amber-50 text-amber-900',
    },
];

export const meetupAnswerLabel = (answer: MeetupAnswer): string => {
    if (answer === null) return 'Pendiente';

    return {
        yes: 'Sí',
        no: 'No',
        maybe: 'Quizás',
    }[answer];
};

export const meetupAnswerClass = (answer: MeetupAnswer): string => {
    if (answer === 'yes') return 'bg-violet-100 text-violet-900';
    if (answer === 'no') return 'bg-red-50 text-red-800';
    if (answer === 'maybe') return 'bg-amber-50 text-amber-900';

    return 'bg-zinc-100 text-zinc-600';
};

/** Fecha completa de la quedada, con mayúscula inicial. */
export const meetupDateLabel = (startsOn: string): string => {
    const date = new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'full',
        timeZone: 'UTC',
    }).format(new Date(startsOn + 'T12:00:00Z'));
    return date.charAt(0).toLocaleUpperCase('es-ES') + date.slice(1);
};

export const meetupTimeLabel = (time: string | null): string =>
    time ? time.slice(0, 5) + ' h' : 'Hora por concretar';

/** Jugadores posibles de un turno: confirmados más los «quizás». */
export const meetupTurnRange = (confirmed: number, maybe: number): string =>
    confirmed ? `${confirmed}–${confirmed + maybe}` : `Hasta ${maybe}`;
