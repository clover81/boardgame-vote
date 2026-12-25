export type TeamResult = 'won' | 'lost';

/** Resultado de una partida: ganadores o, en un cooperativo, el del equipo. */
export interface PlayResult {
    winners: number[];
    teamResult: TeamResult | null;
}

export const emptyPlayResult = (): PlayResult => ({
    winners: [],
    teamResult: null,
});

export const hasPlayResult = (result: PlayResult): boolean =>
    result.winners.length > 0 || result.teamResult !== null;

/**
 * Lo que se puede conservar de un resultado en otro juego: los ganadores
 * que siguen jugando, o el resultado del equipo si el juego también es
 * cooperativo. Null si no queda nada que encaje.
 */
export const carriedPlayResult = (
    result: PlayResult,
    usesTeamResult: boolean,
    participantIds: number[],
): PlayResult | null => {
    if (usesTeamResult) {
        return result.teamResult !== null
            ? { winners: [], teamResult: result.teamResult }
            : null;
    }

    const winners = result.winners.filter((id) => participantIds.includes(id));

    return winners.length > 0 ? { winners, teamResult: null } : null;
};
