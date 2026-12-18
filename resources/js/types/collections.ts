export interface FriendCollection {
    id: number;
    name: string;
    owner_name: string;
    games_count: number;
}

export interface BggSyncItem {
    id?: number;
    bgg_id?: number;
    game_id?: number;
    name?: string;
    base_game?: string;
    reason?: string;
    error?: string;
    reused?: boolean;
}

export interface BggSyncReport {
    games_added: BggSyncItem[];
    expansions_added: BggSyncItem[];
    expansions_pending: BggSyncItem[];
    games_errors?: BggSyncItem[];
    games_inactive?: BggSyncItem[];
    expansions_errors?: BggSyncItem[];
    removal_candidates?: BggPreview['removal_candidates'];
    expansion_removal_candidates?: BggPreview['expansion_removal_candidates'];
    removal_review_unavailable?: boolean;
}

export interface Collection {
    id: number;
    name: string;
    bgg_username: string | null;
    bgg_sync_status:
        | 'idle'
        | 'pending'
        | 'running'
        | 'completed'
        | 'partial'
        | 'failed';
    bgg_sync_started_at: string | null;
    bgg_last_synced_at: string | null;
    bgg_sync_error: string | null;
    bgg_retry_until: number | null;
    bgg_sync_until: number | null;
    bgg_sync_games_added: number;
    bgg_sync_expansions_added: number;
    bgg_sync_expansions_pending: number;
    bgg_sync_report: BggSyncReport | null;

    is_default: boolean;
    is_public: boolean;

    games_count: number;
}

export interface BggPreviewItem {
    bgg_id: number;
    name: string;
    status: 'new' | 'existing';
}

export interface BggPreview {
    username: string;
    removal_review_unavailable?: boolean;
    summary: {
        games: number;
        games_existing: number;
        games_new: number;
        expansions: number;
        expansions_existing: number;
        expansions_new: number;
    };
    games: BggPreviewItem[];
    expansions: BggPreviewItem[];
    removal_candidates: {
        id: number;
        bgg_id: number;
        name: string;
    }[];
    expansion_removal_candidates: {
        id: number;
        bgg_id: number;
        name: string;
        game_id: number;
    }[];
}
