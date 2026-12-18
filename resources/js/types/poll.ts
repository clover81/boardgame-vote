/*
 * Tipos compartidos por la página de una votación y sus componentes.
 */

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
