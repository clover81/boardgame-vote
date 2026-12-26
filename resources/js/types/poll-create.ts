export interface PollCreateExpansion {
    id: number;
    name: string;
}

export interface PollCreateGame {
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

    collection_ids: number[];

    ideal_player_counts: number[];

    total_plays: number;
    last_played_at: string | null;

    expansions: PollCreateExpansion[];
}

export type PollCreateGameSort =
    | 'name'
    | 'group_history'
    | 'wishlist'
    | 'never_first'
    | 'longest_unplayed'
    | 'most_played'
    | 'least_played';

// Coincidencias de «Me apetece jugar» entre los participantes elegidos:
// solo números, calculados en el servidor con las listas compartidas.
export interface PollCreateWishlistMatches {
    shared_lists: number;
    // Si la lista propia del organizador (que cuenta aunque no la comparta)
    // está entre ellas.
    own_list: boolean;
    matches: { game_id: number; interested: number }[];
}

export interface PollCreateWishlistInterest {
    interested: number;
    shared: number;
    own: boolean;
}

export interface PollCreateGroupRecommendation {
    game_id: number;
    rank: number;
    group_plays: number;
    familiar_players: number;
    selected_players: number;
    total_plays: number;
    last_group_played_at: string | null;
    last_selected_played_at: string | null;
}

export interface PollCreatePlayer {
    id: number;
    name: string;
}

export interface PollCreateCollection {
    id: number;
    name: string;
    is_default: boolean;
    games_count: number;
}

export interface PollCreateMeetupSource {
    id: number;
    slot: number;
    name: string;
    poll_name: string;
    game_suggestions: Record<number, string[]>;
    player_ids: number[];
}

export interface PollCreateParentPoll {
    id: number;
    name: string;
    player_ids: number[];
    collection_ids: number[];
}

/** Lo que recibe la página de crear votación. */
export interface PollCreateProps {
    players: PollCreatePlayer[];
    collections: PollCreateCollection[];
    games: PollCreateGame[];
    submissionKey: string;
    initialCandidateId: number | null;
    initialCollectionId: number | null;
    meetupSource?: PollCreateMeetupSource | null;
    parentPoll?: PollCreateParentPoll | null;
}
