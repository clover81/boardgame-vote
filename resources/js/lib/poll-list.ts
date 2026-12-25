import { slotName, slotNameLower, slotSuffixPattern } from './session-slots';
import type {
    PollListGroup,
    PollListPoll,
    PollListStatus,
    PollListStatusFilter,
} from '../types/poll-list';

type GroupablePoll = Pick<
    PollListPoll,
    | 'id'
    | 'name'
    | 'session_position'
    | 'linked_poll_id'
    | 'tie_break_for_poll_id'
    | 'prepare_second_meetup_game_url'
    | 'created_at'
    | 'meetup_date'
    | 'meetup'
>;

interface PollGroupOf<T> extends Omit<PollListGroup, 'polls'> {
    polls: T[];
}

const pollOrder = (poll: GroupablePoll, all: GroupablePoll[]): number => {
    if (poll.tie_break_for_poll_id !== null) {
        const original = all.find(
            (item) => item.id === poll.tie_break_for_poll_id,
        );

        return (original?.session_position ?? 1) * 2 + 1;
    }

    return (poll.session_position ?? 1) * 2;
};

const withoutGameSuffix = (name: string): string =>
    name.replace(slotSuffixPattern, '');

/*
| Una tarjeta por sesión con sus juegos dentro; las votaciones sueltas
| siguen con su propia tarjeta. Un desempate va con su votación original.
*/
export const groupPollList = <T extends GroupablePoll>(
    polls: T[],
): PollGroupOf<T>[] => {
    const groups: PollGroupOf<T>[] = [];
    const byKey = new Map<string, PollGroupOf<T>>();
    const byId = new Map(polls.map((poll) => [poll.id, poll]));

    const groupKey = (poll: T, depth = 0): string => {
        if (poll.meetup !== null) return `meetup-${poll.meetup.id}`;

        if (poll.tie_break_for_poll_id !== null && depth < 3) {
            const original = byId.get(poll.tie_break_for_poll_id);

            if (original) {
                const key = groupKey(original, depth + 1);

                if (!key.startsWith('poll-')) return key;
            }
        }

        if (poll.linked_poll_id !== null && poll.session_position === 2) {
            return `session-${poll.linked_poll_id}`;
        }

        if (poll.linked_poll_id !== null && poll.session_position === 1) {
            return `session-${poll.id}`;
        }

        return `poll-${poll.id}`;
    };

    for (const poll of polls) {
        const key = groupKey(poll);
        let group = byKey.get(key);

        if (!group) {
            const kind = key.startsWith('meetup-')
                ? 'meetup'
                : key.startsWith('session-')
                  ? 'session'
                  : 'single';

            group = {
                key,
                kind,
                title:
                    kind === 'meetup'
                        ? (poll.meetup?.name ?? poll.name)
                        : withoutGameSuffix(poll.name),
                meetupId: poll.meetup?.id ?? null,
                date: null,
                polls: [],
                pendingSecondGameUrl: null,
            };
            byKey.set(key, group);
            groups.push(group);
        }

        group.polls.push(poll);
        group.date ??= poll.meetup_date
            ? `${poll.meetup_date}T12:00:00`
            : poll.created_at;
        group.pendingSecondGameUrl ??= poll.prepare_second_meetup_game_url;

        // Una sesión toma el nombre de su primer juego.
        if (
            group.kind === 'session' &&
            poll.session_position === 1 &&
            poll.tie_break_for_poll_id === null
        ) {
            group.title = withoutGameSuffix(poll.name);
        }
    }

    for (const group of groups) {
        group.polls.sort(
            (a, b) => pollOrder(a, group.polls) - pollOrder(b, group.polls),
        );
    }

    return groups;
};

export const pollGameLabel = (
    poll: Pick<PollListPoll, 'session_position' | 'tie_break_for_poll_id'>,
    group: { polls: Pick<PollListPoll, 'id' | 'session_position'>[] },
): string => {
    if (poll.tie_break_for_poll_id !== null) {
        const original = group.polls.find(
            (item) => item.id === poll.tie_break_for_poll_id,
        );

        return original?.session_position
            ? `Desempate de la ${slotNameLower(original.session_position)}`
            : 'Desempate';
    }

    return poll.session_position ? slotName(poll.session_position) : 'Votación';
};

export const pollStatusLabel = (status: PollListStatus): string => {
    if (status === 'draft') return 'Borrador';
    if (status === 'open') return 'Abierta';

    return 'Cerrada';
};

export const linkedPollStatusLabel = (
    poll: Pick<PollListPoll, 'linked_poll_status'>,
): string | null =>
    poll.linked_poll_status ? pollStatusLabel(poll.linked_poll_status) : null;

/**
 * Lo primero que toca en cada votación. Con un empate sin decidir, lo
 * que toca es resolverlo (en la votación se desempata o se sortea); el
 * registro de la partida sigue a mano, pero en segundo plano.
 */
export const pollPrimaryActionLabel = (
    poll: Pick<PollListPoll, 'status'> &
        Partial<Pick<PollListPoll, 'is_tied' | 'has_registered_play'>>,
): string =>
    poll.status === 'closed'
        ? // Registrada la partida, el empate ya no se resuelve: se jugó.
          pollTieIsPending(poll)
            ? 'Resolver empate'
            : 'Ver resultados'
        : poll.status === 'open'
          ? 'Gestionar votos'
          : 'Ver votación';

/**
 * «Registrar partida» va destacado cuando ya hay juego elegido; con un
 * empate pendiente queda como opción secundaria (se puede registrar lo
 * que de verdad se jugó, pero lo normal es resolver antes el empate).
 */
export const pollRegisterIsSecondary = (
    poll: Pick<PollListPoll, 'is_tied'>,
): boolean => poll.is_tied;

/** Empate que aún hay que decidir: sin partida registrada. */
export function pollTieIsPending(
    poll: Partial<Pick<PollListPoll, 'is_tied' | 'has_registered_play'>>,
): boolean {
    return Boolean(poll.is_tied) && !poll.has_registered_play;
}

/**
 * Votaciones de un grupo según el filtro de estado: las que coinciden se
 * ven enteras; las demás de la misma sesión, solo como acceso breve, para
 * que el contador y lo que se ve digan lo mismo sin romper la sesión.
 */
export const splitGroupByStatus = <T extends Pick<PollListPoll, 'status'>>(
    polls: T[],
    status: PollListStatusFilter,
): { shown: T[]; others: T[] } =>
    status === 'all'
        ? { shown: polls, others: [] }
        : {
              shown: polls.filter((poll) => poll.status === status),
              others: polls.filter((poll) => poll.status !== status),
          };

export const canRegisterPollPlay = (
    poll: Pick<
        PollListPoll,
        'status' | 'has_registered_play' | 'tie_break_for_poll_id'
    >,
): boolean =>
    poll.status === 'closed' &&
    !poll.has_registered_play &&
    poll.tie_break_for_poll_id === null;

/** Acciones además de la principal; si no hay ninguna, la principal ocupa toda la fila. */
export const pollSecondaryActionCount = (poll: PollListPoll): number =>
    [
        poll.can_prepare_second_game || poll.prepare_second_meetup_game_url,
        poll.tie_break_for_poll_id !== null,
        poll.linked_poll_id,
        canRegisterPollPlay(poll),
    ].filter(Boolean).length;

const pollDateFormatter = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

export const formatPollDate = (date: string | null): string =>
    date ? pollDateFormatter.format(new Date(date)) : 'Sin fecha';
