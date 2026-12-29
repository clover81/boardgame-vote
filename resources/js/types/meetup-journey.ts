export type JourneyPhase = 'attendance' | 'voting' | 'result' | 'play';

export type JourneyStepStatus = 'current' | 'done' | 'locked' | 'skipped';

export type JourneySlotState =
    | 'pending'
    | 'voting'
    | 'result'
    | 'played'
    | 'skipped';

export interface JourneyStep {
    key: JourneyPhase;
    label: string;
    status: JourneyStepStatus;
    url: string | null;
}

export interface JourneyGame {
    slot: number;
    label: string;
    state: JourneySlotState;
    /** Resultado aún sin ganador (empate por resolver). */
    tied?: boolean;
    /** Votación abierta que este invitado aún no ha votado. */
    needs_vote?: boolean;
    /** Votación abierta en la que este invitado ya ha votado. */
    voted?: boolean;
    /** Juego elegido, cuando ya hay resultado sin empate. */
    winner?: string | null;
    url: string | null;
}

export interface MeetupJourney {
    phase: JourneyPhase;
    current: JourneyPhase;
    /** Fase en palabras para el organizador ("Votación abierta"…). */
    phase_label?: string | null;
    /** Todos los turnos previstos tienen su partida registrada. */
    completed?: boolean;
    /** Partidas registradas de verdad en la sesión. */
    played_count?: number;
    /** Turnos previstos con su partida (una votación puede dar varias); null sin votación. */
    resolved_slots?: number | null;
    slot: number;
    signature: string;
    status_url: string | null;
    home_url: string | null;
    /** Con la sesión de la cuenta de este invitado: su Inicio. */
    account_home_url?: string | null;
    app_manifest?: string | null;
    account_url?: string | null;
    /** Cuenta del amigo con estadísticas compartidas, tras la partida. */
    statistics_url?: string | null;
    tied?: boolean;
    guest_name?: string | null;
    /** El invitado ya ha respondido a la asistencia. */
    responded?: boolean;
    steps: JourneyStep[];
    games: JourneyGame[];
    /** Notificaciones en el móvil, solo en el enlace personal. */
    push?: { public_key: string; url: string } | null;
}

export interface JourneyPlayPlayer {
    name: string;
    color: string | null;
    is_winner: boolean;
    is_you?: boolean;
}

export interface JourneyPlay {
    id: number;
    played_at: string;
    team_result: 'won' | 'lost' | null;
    game: { id: number; name: string; image_url: string | null };
    expansion_name: string | null;
    players: JourneyPlayPlayer[];
}

export interface MeetupJourneyView {
    mode: 'attendance' | 'waiting' | 'play';
    slot: number;
    waiting: { title: string; text: string } | null;
    plays: JourneyPlay[];
}

/** «¿Ya lo jugasteis?»: la lista de quien mira y los juegos que jugó. */
export interface PlayedWishlist {
    url: string;
    ids: number[] | null;
    at: number;
    game_ids: number[];
}
