export interface PublicCatalogCollection {
    id: number;
    name: string;
}

export interface PublicCatalogGame {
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
    bgg_url: string | null;
    youtube_url: string | null;
    ideal_player_counts: number[];
    collections: PublicCatalogCollection[];
}

export type CatalogDifficulty = '' | 'light' | 'medium' | 'heavy';

export type CatalogSortBy =
    | 'name'
    | 'name_desc'
    | 'duration_asc'
    | 'duration_desc'
    | 'difficulty_asc'
    | 'difficulty_desc';

export type CatalogFilterKey =
    | 'search'
    | 'players'
    | 'collection'
    | 'duration'
    | 'difficulty'
    | 'mode';

export interface CatalogFilterChip {
    key: CatalogFilterKey;
    label: string;
}

export interface CatalogFilterValues {
    search: string;
    playerCount: number | '';
    collectionId: number | '';
    durationLimit: number | '';
    difficulty: CatalogDifficulty;
    selectedGameMode: string;
}
