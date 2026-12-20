export interface SuggestionGame {
    id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: string | number | null;
    game_modes: string[] | null;
    game_mode: string | null;
    ideal_player_counts: number[];
    detail_url: string;
}

export interface SuggestionGameDetail {
    description: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
}

export type SuggestionGameDetailState =
    | SuggestionGameDetail
    | 'loading'
    | 'error';

export type SuggestionPlayerFilter = number | 'auto' | 'all';
