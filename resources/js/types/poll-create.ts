export interface PollCreateExpansion {
    id: number;
    name: string;
}

export interface PollCreateGame {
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

    collection_ids: number[];

    ideal_player_counts: number[];

    total_plays: number;
    last_played_at: string | null;

    expansions: PollCreateExpansion[];
}

export type PollCreateGameSort =
    | 'name'
    | 'group_history'
    | 'never_first'
    | 'longest_unplayed'
    | 'most_played'
    | 'least_played';
