export interface GroupStatistics {
    player_name: string;
    player_color: string | null;
    total_plays: number;
    unique_games: number;
    personal_plays: number;
    personal_wins: number;

    ranking: GroupRankingPlayer[];
    companions: GroupCompanion[];

    top_games: {
        id: number;
        name: string;
        image_url: string | null;
        catalog_url?: string | null;
        times_played: number;
    }[];

    recent_plays: {
        id: number;
        played_at: string;
        game_name: string;
        image_url: string | null;
        catalog_url?: string | null;
        team_result: 'won' | 'lost' | null;
        is_winner: boolean;
    }[];
}

export interface GroupRankingPlayer {
    id: number;
    name: string;
    color: string | null;
    is_me: boolean;
    total_plays: number;
    wins: number;
    known_results: number;
    win_rate: number | null;
    team_wins: number;
    known_team_results: number;
}

export interface GroupCompanion {
    id: number;
    name: string;
    color: string | null;
    plays_together: number;
}

export interface GroupView {
    is_owner: boolean;
    preview_player_id: number | null;
    player_name: string | null;
    players: { id: number; name: string }[];
}
