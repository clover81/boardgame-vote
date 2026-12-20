import type { PublicCatalogGame } from '@/types/catalog';

export interface SuggestionGame extends PublicCatalogGame {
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
