export interface GameEditCollection {
    id: number;
    name: string;
    is_default: boolean;
    game_expansions_count: number;
}

export interface GameEditExpansion {
    id: number;
    bgg_id: number | null;
    name: string;
    image_url: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    notes: string | null;
    is_active: boolean;
}

export interface GameEditBggResult {
    id: number;
    name: string;
    year_published: number | null;
}

export interface GameEditGame {
    id: number;
    bgg_id: number | null;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;

    game_mode: string | null;
    game_modes: string[] | null;

    short_description: string | null;
    additional_information: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];
    expansions: GameEditExpansion[];
}
