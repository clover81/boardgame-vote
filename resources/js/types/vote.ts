// Tipos de la página pública de votación.

export interface VoteRecord {
    candidate_id: number;
    position: number;
}

export interface VoteParticipant {
    id: number;
    display_name: string;
    color: string | null;
    votes: VoteRecord[];
}

export interface VoteExpansion {
    id: number;
    name: string;
}

export interface VoteGame {
    id: number;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;

    game_mode: string | null;
    game_modes: string[];

    short_description: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];
}

export interface VoteCandidateHistoryParticipant {
    participant_id: number;
    display_name: string;

    play_count: number;

    tracked: boolean;
}

export interface VoteCandidateHistory {
    total_plays: number;

    last_played_at: string | null;

    participants: VoteCandidateHistoryParticipant[];
}

export interface VoteCandidate {
    id: number;
    note: string | null;

    expansion: VoteExpansion | null;

    game: VoteGame;

    history: VoteCandidateHistory;
}

export interface VoteResult {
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

export interface VotePoll {
    id: number;
    name: string;
    token: string;
    session_position: 1 | 2 | null;

    status: 'draft' | 'open' | 'closed';
    voting_deadline_label?: string | null;

    has_clear_winner: boolean;
    tie_break_outcome: {
        poll_id: number;
        status: 'draft' | 'open' | 'closed';
        has_counted_votes: boolean;
        draw_game_ids: number[];
        winner: {
            game_id: number;
            game_name: string;
            votes: number;
            method: 'votes' | 'draw';
        } | null;
    } | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;
    required_vote_count: number;

    participants: VoteParticipant[];
    candidates: VoteCandidate[];
}

export interface VoteLinkedSession {
    name: string;
    status: 'open' | 'closed';
    is_tied: boolean;
    session_position: 1 | 2;
    candidates: Array<{
        id: number;
        is_winner: boolean;
        note: string | null;
        expansion_name: string | null;
        game: Pick<
            VoteGame,
            | 'name'
            | 'image_url'
            | 'min_players'
            | 'max_players'
            | 'min_playtime'
            | 'max_playtime'
            | 'short_description'
            | 'youtube_url'
            | 'bgg_url'
        >;
    }>;
}
