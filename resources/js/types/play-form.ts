// Tipos de los formularios para registrar y editar partidas.

export interface PlayFormExpansion {
    id: number;
    name: string;
}

export interface PlayFormGame {
    id: number;
    name: string;
    uses_team_result: boolean;
    image_url: string | null;
    expansions: PlayFormExpansion[];
    /** Solo al registrar a mano: para mostrar primero los recientes. */
    last_played_on?: string | null;
    plays_count?: number;
}

export interface PlayFormPlayer {
    id: number;
    name: string;
}

// Juego al registrar desde una votación: trae la expansión prevista.
export interface PlayPollGame extends PlayFormGame {
    planned_expansion_id: number | null;
}

export interface PlayPollCandidate {
    id: number;
    game: {
        id: number;
        name: string;
    };
    planned_expansion_id: number | null;
}

export interface PlayPollSummary {
    id: number;
    name: string;
    has_clear_winner: boolean;
    has_recorded_votes: boolean;
}
