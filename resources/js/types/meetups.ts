import type { Component } from 'vue';

export type MeetupAnswer = 'yes' | 'no' | 'maybe' | null;
export type MeetupActivity = 'first_game' | 'second_game' | 'dinner';

export interface MeetupInvitation {
    id: number;
    display_name: string;
    color: string | null;
    first_game: MeetupAnswer;
    second_game: MeetupAnswer;
    dinner: MeetupAnswer;
    comment: string | null;
    responded_at: string | null;
    response_version: string;
    available_for_poll: boolean;
    personal_url: string | null;
    share_url: string | null;
    whatsapp_phone: string | null;
    email_alerts: boolean;
    push_alerts: boolean;
    player_id: number | null;
    account_status: 'self' | 'linked' | 'pending' | 'none' | null;
    can_invite_account: boolean;
}

export interface MeetupDetails {
    id: number;
    name: string;
    starts_on: string;
    first_game_time: string | null;
    has_second_game: boolean;
    has_passed?: boolean;
    has_manual_plays?: boolean;
    manual_plays?: { id: number; game: string }[];
    second_game_time: string | null;
    has_dinner: boolean;
    dinner_time: string | null;
    description: string | null;
    status: string;
    notify_by_email: boolean;
    response_push_available?: boolean;
    mail_notifications_available: boolean;
    response_deadline: string | null;
    attendance_reminder_sent: boolean;
    guest_notifications_available: boolean;
    accepting_responses: boolean;
    attendance_updated: boolean;
    opening_issue: 'past' | 'expired' | 'no_guests' | null;
    can_edit: boolean;
    can_change_voting_mode: boolean;
    skip_voting: boolean;
    google_calendar_url: string | null;
}

export interface MeetupGameProposal {
    id: number;
    name: string;
    proposers: string[];
}

export interface MeetupPollSummary {
    id: number;
    name: string;
    status: string;
    meetup_slot: number;
    has_registered_play: boolean;
    is_tied: boolean;
    participants_count: number;
    voted_count?: number | null;
    confirmed_not_in_poll: string[];
    poll_not_confirmed: string[];
}

export interface MeetupAccountInvite {
    invitation_id: number;
    url: string;
    email: string;
}

export interface MeetupActivityOption {
    key: MeetupActivity;
    label: string;
    shortLabel: string;
    icon: Component;
    visible: boolean;
}

export interface MeetupPollCardData {
    slot: number;
    key: MeetupActivity;
    label: string;
    icon: Component;
    time: string | null;
    visible: boolean;
    poll: MeetupPollSummary | undefined;
    proposals: MeetupGameProposal[];
    reviewProposalsUrl: string | null;
    confirmed: MeetupInvitation[];
    available: number;
    hasDifferences: boolean;
}
