export interface DiscoveryGame {
    bgg_id: number;
    name: string;
    year: number | null;
    rank: number | null;
    rating: number | string | null;
    ratings_count: number | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: number | string | null;
    thumbnail_url: string | null;
    categories: string | null;
    mechanisms: string | null;
    details_at: string | null;
    best_votes: number | null;
    recommended_votes: number | null;
    not_recommended_votes: number | null;
    owned: number | null;
    shared: number | null;
    priority: number | null;
    notes: string | null;
    target_price: number | string | null;
}
