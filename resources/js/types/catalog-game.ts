export interface CatalogCollection {
    id: number;
    name: string;
}

export interface CatalogExpansion {
    id: number;
    name: string;
    image_url: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
}

export interface CatalogGameDetail {
    id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: string | number | null;
    game_mode: string | null;
    game_modes: string[];
    short_description: string | null;
    full_description: string | null;
    additional_information: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    ideal_player_counts: number[];
    collections: CatalogCollection[];
    expansions: CatalogExpansion[];
}
