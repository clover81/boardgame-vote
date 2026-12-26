import type { TeamResult } from '@/lib/play-results';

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

export interface GameExpansion {
    id: number;
    bgg_id: number | null;
    name: string;
    image_url: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    notes: string | null;
    is_active: boolean;
}

export interface GameDetails {
    id: number;
    is_active: boolean;
    bgg_id: number | null;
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
    full_description: string | null;
    additional_information: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];

    expansions: GameExpansion[];
}

export interface GameHistoryPlayer {
    id: number;
    name: string;
    is_winner: boolean;
    score?: number | null;
}

export interface GameHistoryExpansion {
    id: number;
    name: string;
}

export interface GameHistoryPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    team_score?: number | null;
    notes: string | null;

    expansion: GameHistoryExpansion | null;

    players: GameHistoryPlayer[];
}

export interface GameHistory {
    total_plays: number;
    last_played_at: string | null;
    current_page: number;
    last_page: number;
    plays: GameHistoryPlay[];
}

export interface CatalogCollection {
    id: number;
    name: string;
}

export interface CatalogGame {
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

    bgg_id: number | null;

    ideal_player_counts: number[];

    collections: CatalogCollection[];

    total_plays: number;
    last_played_at: string | null;
}

export interface CatalogCollectionOption extends CatalogCollection {
    is_default: boolean;

    games_count: number;
}
