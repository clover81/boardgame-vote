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
}

export interface PollRegisteredPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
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
