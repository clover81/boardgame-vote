import { slotName, slotNameLower } from './session-slots';
import type { MeetupJourney } from '@/types/meetup-journey';

export interface NextStepMeetup {
    id: number;
    status: string;
    has_second_game: boolean;
    skip_voting: boolean;
    can_edit: boolean;
    // Cambiar a sin votación también se puede con la sesión ya pasada
    // (para registrar lo que se jugó); editarla, no.
    can_change_voting_mode: boolean;
    // Pasado el día ya no se preparan ni abren votaciones: solo queda
    // registrar lo que se jugó.
    has_passed?: boolean;
}

export interface NextStepPoll {
    id: number;
    status: string;
    meetup_slot: number;
    has_registered_play: boolean;
    is_tied?: boolean;
    // Juego ganador o, con empate, los juegos empatados.
    winner?: string | null;
    tied_games?: string[];
    // Partidas ya registradas: a qué se jugó y quién ganó en cada una.
    plays?: PlaySummary[];
}

export interface MeetupNextStep {
    text: string;
    label?: string;
    href?: string;
    // Una acción en vez de una página (p. ej. pasar a sin votación).
    method?: 'patch';
    data?: Record<string, boolean>;
    // Varias votaciones abiertas a la vez: un botón para cada una.
    links?: { label: string; href: string }[];
}

// "Azul, Cascadia y Catan".
const listJoin = (items: string[]) =>
    items.length > 1
        ? `${items.slice(0, -1).join(', ')} y ${items[items.length - 1]}`
        : (items[0] ?? '');

// Una partida registrada: a qué se jugó y cómo acabó.
export interface PlaySummary {
    game: string;
    winners: string[];
    team_result?: 'won' | 'lost' | null;
}

/**
 * Cómo acabó una partida, sin el juego: "ganó Ana", "ganaron Ana y Miki",
 * "ganasteis todos", "ganó el juego"; null si no hay resultado. En las
 * cooperativas manda el resultado del equipo.
 */
export function playResultText(play: PlaySummary): string | null {
    if (play.team_result === 'won') return 'ganasteis todos';
    if (play.team_result === 'lost') return 'ganó el juego';
    if (!play.winners.length) return null;

    return `${play.winners.length > 1 ? 'ganaron' : 'ganó'} ${listJoin(play.winners)}`;
}

/**
 * Qué le toca hacer al organizador para que la sesión avance a la
 * siguiente fase. Lo usan el panel de la sesión y la pantalla de inicio.
 */
export function meetupNextStep(
    meetup: NextStepMeetup,
    polls: NextStepPoll[],
    journey: MeetupJourney | null,
    // Desde dónde se muestra: los enlaces vuelven después a ese sitio.
    origin: 'meetup' | 'dashboard' = 'meetup',
): MeetupNextStep {
    const fromDashboard = origin === 'dashboard';
    const pollUrl = (id: number, extra = '') =>
        `/polls/${id}?${fromDashboard ? 'back=%2Fdashboard' : 'from=meetup'}${extra}`;

    if (meetup.status === 'cancelled') {
        return { text: 'La sesión está cancelada.' };
    }

    if (meetup.status === 'draft' || !journey) {
        return {
            text: 'La sesión está en borrador. Ábrela para enviar el enlace personal a cada invitado.',
            label: 'Revisar y abrir sesión',
            href: `/meetups/${meetup.id}${fromDashboard ? '?from=dashboard' : ''}`,
        };
    }

    const status = (key: MeetupJourney['current']) =>
        journey.steps.find((step) => step.key === key)?.status;
    // Primero el juego que se está mirando en la vista previa.
    const slots = meetup.has_second_game
        ? journey.slot === 2
            ? [2, 1]
            : [1, 2]
        : [1];
    const pollFor = (slot: number) =>
        polls.find((poll) => poll.meetup_slot === slot);
    // Cada turno se nombra igual que en la asistencia: «primera partida».
    const partidaLabel = (slot: number) =>
        meetup.has_second_game ? ` de la ${slotNameLower(slot)}` : '';

    if (meetup.skip_voting) {
        // La partida va a esta sesión, no a cualquiera de ese día; desde
        // Inicio, volver y guardar regresan a Inicio.
        const registerHref = `/plays/create?meetup=${meetup.id}${fromDashboard ? '&back=%2Fdashboard' : ''}`;

        if (journey.completed) {
            return {
                text: '¡Sesión completada! Los invitados ya ven la partida.',
            };
        }

        // Dos partidas previstas y solo una registrada: falta la otra.
        if (status('play') === 'done') {
            return {
                text: 'Hay una partida registrada de las dos previstas. Si jugasteis otra, regístrala y aparecerá en el enlace de todos.',
                label: 'Registrar otra partida',
                href: registerHref,
            };
        }

        return {
            text: 'Sin votación: cuando juguéis, registra la partida de ese día y aparecerá en el enlace de todos.',
            label: 'Registrar partida',
            href: registerHref,
        };
    }

    const openPolls = [1, 2]
        .map((slot) => pollFor(slot))
        .filter((poll) => poll?.status === 'open') as NextStepPoll[];

    if (openPolls.length > 1) {
        return {
            text: 'Votaciones abiertas de las dos partidas. Ciérralas cuando hayan votado y todos verán el resultado.',
            links: openPolls.map((poll) => ({
                label: `Votación ${slotNameLower(poll.meetup_slot)}`,
                href: pollUrl(poll.id),
            })),
        };
    }

    for (const slot of slots) {
        const poll = pollFor(slot);

        if (poll?.status === 'open') {
            return {
                text: `Votación${partidaLabel(slot)} abierta. Ciérrala cuando hayan votado y todos verán el resultado.`,
                label: 'Ver votación',
                href: pollUrl(poll.id),
            };
        }
    }

    // Lo ya decidido, para decirlo con nombre: "Primera partida: Azul".
    // Y lo ya jugado, con quién ganó: "Primera partida: Azul, ganó Miki".
    const describe = (poll: NextStepPoll) => {
        if (poll.plays?.length) {
            const played = poll.plays
                .map((play) => {
                    const result = playResultText(play);

                    return result ? `${play.game}, ${result}` : play.game;
                })
                .join('; ');

            return `${meetup.has_second_game ? `${slotName(poll.meetup_slot)}: ` : 'Se jugó '}${played}.`;
        }

        return meetup.has_second_game
            ? `${slotName(poll.meetup_slot)}: ${poll.winner}.`
            : `Juego elegido: ${poll.winner}.`;
    };
    const decided = (except?: number) =>
        [1, 2]
            .filter((slot) => slot !== except)
            .map((slot) => pollFor(slot))
            .filter(
                (poll): poll is NextStepPoll =>
                    !!poll &&
                    poll.status === 'closed' &&
                    (!!poll.plays?.length || !!poll.winner),
            )
            .map(describe)
            .join(' ');

    // Un empate hay que resolverlo antes de la sesión: va por delante de
    // registrar la partida de otro juego, que se hace después de jugar.
    for (const slot of [1, 2]) {
        const poll = pollFor(slot);

        if (
            poll?.status === 'closed' &&
            !poll.has_registered_play &&
            poll.is_tied
        ) {
            const between = poll.tied_games?.length
                ? ` entre ${listJoin(poll.tied_games)}`
                : '';

            return {
                text: [
                    decided(slot),
                    `La votación${partidaLabel(slot)} ha acabado en empate${between}. Resuélvelo con un desempate o un sorteo para que los invitados vean el juego elegido.`,
                ]
                    .filter(Boolean)
                    .join(' '),
                label: 'Resolver empate',
                href: pollUrl(poll.id),
            };
        }
    }

    // Pasado el día sin que ninguna votación llegara a abrirse, la sesión
    // fue en la práctica sin votación: se registra lo que se jugó así.
    if (
        meetup.has_passed &&
        !polls.some((poll) => ['open', 'closed'].includes(poll.status))
    ) {
        return {
            text: 'La votación no llegó a abrirse. Si jugasteis, pasa la sesión a sin votación y registra lo que jugasteis: aparecerá en el enlace de todos.',
            label: 'Registrar sin votación',
            href: meetup.can_change_voting_mode
                ? `/meetups/${meetup.id}/voting`
                : undefined,
            method: 'patch',
            data: { skip_voting: true },
        };
    }

    // Antes de la sesión, primero que todos los juegos queden decididos
    // (preparar y abrir votaciones); registrar partidas va después de
    // jugar. Pasado el día, solo queda registrar.
    for (const slot of meetup.has_passed ? [] : slots) {
        const poll = pollFor(slot);

        if (!poll) {
            if (status('attendance') === 'current') {
                return {
                    text: 'Los invitados están confirmando y proponiendo juegos. Cuando quieras, prepara la votación revisando sus sugerencias.',
                    label: 'Ver sugerencias y preparar votación',
                    href: meetup.can_edit
                        ? `/polls/create?meetup_id=${meetup.id}&meetup_slot=${slot}&propuestas=1#poll-candidates`
                        : undefined,
                };
            }

            return {
                text: [
                    decided(slot),
                    `Siguiente paso: preparar la votación${partidaLabel(slot)}. Verás las sugerencias de cada invitado y tú decides los juegos.`,
                ]
                    .filter(Boolean)
                    .join(' '),
                label: 'Preparar votación',
                href: `/polls/create?meetup_id=${meetup.id}&meetup_slot=${slot}&propuestas=1#poll-candidates`,
            };
        }

        if (poll.status === 'draft') {
            return {
                text: [
                    decided(slot),
                    `La votación${partidaLabel(slot)} está en borrador. Ábrela y aparecerá en el enlace de cada invitado.`,
                ]
                    .filter(Boolean)
                    .join(' '),
                label: 'Revisar y abrir votación',
                href: pollUrl(poll.id, '&propuestas=1#candidatos'),
            };
        }
    }

    for (const slot of slots) {
        const poll = pollFor(slot);

        if (poll?.status === 'closed' && !poll.has_registered_play) {
            const chosen =
                decided() ||
                `Ya hay juego elegido${meetup.has_second_game ? ` para la ${slotNameLower(slot)}` : ''}.`;

            return {
                text: `${chosen} Después de jugar, registra la ${meetup.has_second_game ? slotNameLower(slot) : 'partida'} para cerrar el recorrido.`,
                label: 'Registrar partida',
                href: `/polls/${poll.id}/register-play?from=${origin}`,
            };
        }
    }

    // Solo se anuncia el final con todos los turnos resueltos.
    if (journey.completed) {
        return {
            text: [
                '¡Sesión completada!',
                decided(),
                'Los invitados ya ven cómo fue.',
            ]
                .filter(Boolean)
                .join(' '),
        };
    }

    // Pasado el día, algún turno se quedó sin votación (o en borrador) y
    // sin partida: se dice lo que hay, sin pedir que se prepare nada.
    const missing = slots
        .filter((slot) => {
            const poll = pollFor(slot);

            return !poll || !['open', 'closed'].includes(poll.status);
        })
        .sort((a, b) => a - b);

    return {
        text: [
            'Registro incompleto.',
            decided(),
            missing.length
                ? `${missing.length > 1 ? 'Las partidas' : `La ${slotNameLower(missing[0])}`} no ${missing.length > 1 ? 'llegaron' : 'llegó'} a votarse, así que no ${missing.length > 1 ? 'tienen' : 'tiene'} partida registrada.`
                : '',
        ]
            .filter(Boolean)
            .join(' '),
    };
}
