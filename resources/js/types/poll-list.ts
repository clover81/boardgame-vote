export interface PollListCollection {
    id: number;
    name: string;

    is_default?: boolean;
}

export type PollListStatus = 'draft' | 'open' | 'closed';

export type PollListStatusFilter = 'all' | PollListStatus;

export interface PollListPoll {
    id: number;
    name: string;
    token: string;

    status: PollListStatus;
    session_position: 1 | 2 | null;
    can_prepare_second_game: boolean;
    prepare_second_meetup_game_url: string | null;
    linked_poll_id: number | null;
    linked_poll_status: PollListStatus | null;
    tie_break_for_poll_id: number | null;

    participants_count: number;
    candidates_count: number;
    has_registered_play: boolean;
    votes_count: number;
    /** Juego ganador de una votación cerrada (con su desempate, si lo hubo). */
    winner_game: string | null;
    /** Cerrada con empate todavía sin decidir. */
    is_tied: boolean;
    delete_block_reason: string | null;

    collections?: PollListCollection[];

    created_at: string | null;
    meetup_date: string | null;
    meetup: { id: number; name: string } | null;
}

export interface PollListGroup {
    key: string;
    /** single: votación suelta; session: dos juegos sin sesión. */
    kind: 'meetup' | 'session' | 'single';
    title: string;
    meetupId: number | null;
    /** Fecha lista para formatPollDate. */
    date: string | null;
    polls: PollListPoll[];
    pendingSecondGameUrl: string | null;
}

export interface PollListFilters {
    collection_id: number | null;

    status: PollListStatus | '';

    search: string;
}
