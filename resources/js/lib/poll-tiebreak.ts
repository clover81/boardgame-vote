export interface RankedPollResult {
    points: number;
    first_votes: number;
    second_votes: number;
    is_winner: boolean;
}

export interface SecondPreferenceTieBreak {
    winnerSecondVotes: number;
    nextBestSecondVotes: number;
}

/**
 * Cuándo las 2.ª opciones decidieron el ganador, según la regla de la
 * votación (scoring_version): con la 2 deciden en cualquier empate a puntos;
 * con la 1 (votaciones cerradas antes del cambio) solo si además había
 * empate en 1.ª opciones.
 */
export function getSecondPreferenceTieBreak(
    results: readonly RankedPollResult[],
    scoringVersion = 2,
): SecondPreferenceTieBreak | null {
    const winner = results.find((result) => result.is_winner);
    if (!winner) return null;

    const rivals = results.filter(
        (result) =>
            result !== winner &&
            result.points === winner.points &&
            (scoringVersion !== 1 || result.first_votes === winner.first_votes),
    );

    if (!rivals.length) return null;

    const nextBestSecondVotes = Math.max(
        ...rivals.map((result) => result.second_votes),
    );

    if (winner.second_votes <= nextBestSecondVotes) {
        return null;
    }

    return {
        winnerSecondVotes: winner.second_votes,
        nextBestSecondVotes,
    };
}

export function drawFinalists(
    results: readonly {
        game: { id: number; name: string };
        is_top_tie: boolean;
    }[],
    ids: readonly number[] = [],
): string {
    return results
        .filter((row) => row.is_top_tie && ids.includes(row.game.id))
        .map((row) => row.game.name)
        .join(' · ');
}

export function pendingTieBreakMessage(round: {
    status: 'draft' | 'open' | 'closed';
    has_counted_votes: boolean;
}): string {
    if (round.status === 'closed') {
        return round.has_counted_votes
            ? 'La ronda de desempate también terminó empatada.'
            : 'La ronda de desempate se cerró sin votos. El empate original sigue sin resolverse.';
    }

    return round.status === 'open'
        ? 'Hay una votación de desempate en marcha.'
        : 'Se está preparando una votación de desempate.';
}

/**
 * Cómo se puntúa la votación y cómo se deshace un empate a puntos, según su
 * regla (scoring_version): con la 2 deciden antes las 2.ª opciones; con la 1
 * (votaciones cerradas antes del cambio), las 1.ª.
 */
export function pollScoringExplanation(poll: {
    required_vote_count: number;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;
}): string {
    if (poll.single_choice || poll.ranking_slots === 1) {
        return 'Un voto por persona.';
    }

    const points =
        poll.required_vote_count === 3
            ? 'Primera opción: 3 puntos. Segunda: 2. Tercera: 1.'
            : 'Primera opción: 2 puntos. Segunda opción: 1 punto.';

    const tieBreak =
        poll.scoring_version === 1
            ? 'En caso de empate, se priorizan las primeras opciones y después las segundas.'
            : 'En caso de empate, se priorizan las segundas opciones y después las primeras.';

    return `${points} ${tieBreak}`;
}
