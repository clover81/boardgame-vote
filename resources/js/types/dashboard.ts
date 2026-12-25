import type { InvitedMeetup } from '@/components/InvitedMeetups.vue';
import type { NextStepPoll, PlaySummary } from '@/lib/meetup-next-step';
import type { MeetupJourney } from '@/types/meetup-journey';

export interface DashboardSummary {
    open_polls_count: number;
    pending_plays_count: number;
}

export interface DashboardOpenPoll {
    id: number;
    name: string;
    slot_label?: string | null;
    participants_count: number;
    candidates_count: number;
}

export interface DashboardFriendCatalog {
    browse_url: string;
    wishlist_url: string;
}

export interface DashboardWishlistSharing {
    shared: boolean;
    organizer: string;
}

export interface DashboardFriendHome {
    catalog?: DashboardFriendCatalog | null;
    wishlist_sharing?: DashboardWishlistSharing | null;
    meetups: InvitedMeetup[];
    group_access: boolean;
    group_plays: DashboardRecentPlay[];
    organizes: boolean;
    last_meetup?: DashboardLastMeetup | null;
}

export interface DashboardLastMeetup {
    id: number;
    name: string;
    starts_on: string;
    url: string;
    games: PlaySummary[];
}

export interface DashboardPendingPlay {
    id: number;
    name: string;
    slot_label?: string | null;
    is_tied?: boolean;
}

export interface DashboardRecentPlay {
    id: number;
    played_at: string;
    team_result: 'won' | 'lost' | null;
    game: { id: number; name: string; image_url: string | null };
    expansion: { id: number; name: string } | null;
    players: {
        id: number;
        name: string;
        color: string | null;
        is_winner: boolean;
    }[];
}

export interface DashboardMeetupSummary {
    id: number;
    name: string;
    starts_on: string;
    first_game_time: string | null;
    status: string;
    invitations_count: number;
    responded_count: number;
    attending_count: number;
    phase_label?: string | null;
    has_second_game: boolean;
    /** Qué progreso importa ahora: votos, respuestas o ninguno. */
    progress_phase: 'voting' | 'attendance' | null;
    /** Votos de cada partida mientras la votación está abierta. */
    vote_progress?: { slot: number; voted: number; total: number }[];
}

export interface DashboardNextMeetup extends DashboardMeetupSummary {
    skip_voting: boolean;
    has_passed: boolean;
    can_edit: boolean;
    can_change_voting_mode: boolean;
    polls: NextStepPoll[];
    journey: MeetupJourney | null;
}
