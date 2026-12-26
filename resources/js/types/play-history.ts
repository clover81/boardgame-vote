// Tipos del historial de partidas.
import type { TeamResult } from '@/lib/play-results';

export interface PlayHistoryPlayer {
    id: number;
    name: string;
    is_winner: boolean;
    /** Puntos, si se anotaron (null: sin puntuación). */
    score?: number | null;
}

export interface PlayHistoryGame {
    id: number;
    name: string;
    image_url: string | null;
}

export interface PlayHistoryExpansion {
    id: number;
    name: string;
}

export interface PlayHistoryPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    team_score?: number | null;
    notes: string | null;
    poll: { id: number; name: string } | null;
    game: PlayHistoryGame;
    expansion: PlayHistoryExpansion | null;
    players: PlayHistoryPlayer[];
}

export interface PlayHistoryStats {
    total_plays: number;
    unique_games: number;
    unique_players: number;
}

export type PlayHistorySort = 'newest' | 'oldest';
