/*
 * Tipos compartidos por la página de una votación y sus componentes.
 */

import type { TeamResult } from '@/lib/play-results';

export interface PollExpansion {
    id: number;
    name: string;
}

export interface PollGame {
    id: number;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;
    game_mode: string;

    short_description: string | null;

    ideal_player_counts: number[];
}

export interface PollCandidate {
    id: number;
    note: string | null;

    /*
     * Expansión prevista para esta
     * votación concreta.
     */
    expansion: PollExpansion | null;

    game: PollGame;
}

export interface PollAvailableGame {
    min_players: number;
    max_players: number;
    id: number;
    name: string;
    image_url: string | null;
    in_poll_collections: boolean;
}

export interface PollResult {
    candidate_id: number;

    game: {
        id: number;
        name: string;
        image_url: string | null;
    };

    first_votes: number;
    second_votes: number;
    third_votes: number;

    points: number;

    rank: number;

    is_winner: boolean;
    is_top_tie: boolean;
}

export interface PollRegisteredPlayPlayer {
    id: number;
    name: string;
    is_winner: boolean;
    score?: number | null;
}

export interface PollRegisteredPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    team_score?: number | null;
    game: {
        id: number;
        name: string;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    players: PollRegisteredPlayPlayer[];
}

/** Ronda de desempate de una votación cerrada con empate en cabeza. */
export interface PollTieBreakOutcome {
    poll_id: number;
    status: 'draft' | 'open' | 'closed';
    has_counted_votes: boolean;
    draw_game_ids: number[];
    winner: PollTieBreakWinner | null;
}

/** Ganador definitivo, por la ronda adicional o por sorteo. */
export interface PollTieBreakWinner {
    game_id: number;
    game_name: string;
    votes: number;
    method: 'votes' | 'draw';
}

export interface PollTieBreakLink {
    id: number;
    status: 'draft' | 'open' | 'closed';
}

export interface PollParticipant {
    id: number;
    display_name: string;
    vote_token: string | null;
    color: string | null;
    has_voted: boolean;
}

export interface PollShowCollection {
    id: number;
    name: string;
}

export interface PollRegisteredPlayDetails extends PollRegisteredPlay {
    id: number;
    played_at: string;
    game: {
        id: number;
        name: string;
        image_url: string | null;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    was_candidate: boolean;
    was_winner: boolean;
}

/** La votación tal como la recibe su ficha de administración. */
export interface PollShow {
    id: number;
    name: string;
    token: string;

    status: 'draft' | 'open' | 'closed';
    voting_deadline: string | null;
    voting_deadline_label: string | null;
    voting_deadline_passed: boolean;

    has_clear_winner: boolean;
    can_create_tie_break: boolean;
    can_draw_tie_break: boolean;
    tie_break_outcome: PollTieBreakOutcome | null;
    tie_break_poll: PollTieBreakLink | null;
    original_poll: {
        id: number;
        name: string;
    } | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;

    session_position: 1 | 2 | null;
    planned_second_game: boolean;
    can_add_second_game: boolean;
    meetup_id: number | null;
    game_suggestions: Record<number, string[]>;
    prepare_second_meetup_game_url: string | null;
    addable_meetup_guests: { id: number; display_name: string }[];
    leaving_meetup_participants: {
        id: number;
        display_name: string;
        voted: boolean;
    }[];
    meetup_guest_addition_error: string | null;
    meetup_guest_addition_warning: string | null;
    opening_candidate_error: string | null;
    opening_meetup_error: string | null;
    opening_incompatible_candidate_ids: number[];
    addition_incompatible_candidate_ids: number[];
    meetup_accepts_responses: boolean;
    meetup_attendance: {
        confirmed_not_in_poll: string[];
        poll_not_confirmed: string[];
    } | null;
    linked_poll: {
        id: number;
        name: string;
        status: 'draft' | 'open' | 'closed';
    } | null;
    redo?: { block_reason: string | null; requires_word: boolean } | null;

    participants_count: number;
    voted_participants_count: number;
    required_votes: number;
    candidate_count: number;
    required_vote_count: number;

    participants: PollParticipant[];
    candidates: PollCandidate[];
    collections: PollShowCollection[];
    plays: PollRegisteredPlay[];
    registered_play: PollRegisteredPlayDetails | null;
}
