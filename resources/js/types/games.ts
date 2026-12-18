export interface BggSearchResult {
    bgg_id: number;
    name: string;
    year: number | null;
    image_url: string | null;
    thumbnail_url: string | null;
    bgg_url: string;
}

export interface BggGameDetail {
    bgg_id: number;
    name: string;

    image_url: string | null;
    thumbnail_url: string | null;

    year_published: number | null;

    min_players: number | null;
    max_players: number | null;

    min_playtime: number | null;
    max_playtime: number | null;
    playing_time: number | null;

    complexity: number | null;

    suggested_ideal_player_counts: number[];

    description: string;

    bgg_url: string;
}

export interface ExistingBggGame {
    id: number;
    name: string;
    image_url: string | null;
    bgg_id: number | null;
    collection_ids: number[];
    collections: {
        id: number;
        name: string;
    }[];
}

export interface BggExpansion {
    bgg_id: number;
    name: string;
    bgg_url: string;
}
