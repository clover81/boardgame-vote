import type { Component } from 'vue';

export type MeetupAnswer = 'yes' | 'no' | 'maybe' | null;
export type MeetupActivityKey = 'first_game' | 'second_game' | 'dinner';

export interface MeetupGuest {
    id: number;
    display_name: string;
    color: string | null;
}

export interface MeetupOwnResponse extends MeetupGuest {
    first_game: MeetupAnswer;
    second_game: MeetupAnswer;
    dinner: MeetupAnswer;
    comment: string | null;
}

export interface MeetupActivity {
    key: MeetupActivityKey;
    label: string;
    icon: Component;
    time: string | null;
}

export interface MeetupAttendanceProgress {
    responded: number;
    total: number;
    turns: { slot: number; confirmed: number; maybe: number }[];
}
