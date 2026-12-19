import type {
    VoteCandidate,
    VotePoll,
    VoteRecord,
    VoteResult,
} from '@/types/vote';

import { normalizeSearchText } from './search-text';

/*
|--------------------------------------------------------------------------
| Página de votar: cálculos sin estado
|--------------------------------------------------------------------------
*/

export type VoteCandidateSort = 'name' | 'name_desc';

type ScoringPoll = Pick<VotePoll, 'ranking_slots' | 'single_choice'>;

/** Juegos que encajan con la búsqueda, ordenados por nombre. */
export const filterVoteCandidates = (
    candidates: readonly VoteCandidate[],
    search: string,
    sort: VoteCandidateSort,
): VoteCandidate[] => {
    const terms = normalizeSearchText(search).split(' ').filter(Boolean);

    return candidates
        .filter(({ game }) => {
            const name = normalizeSearchText(game.name);
            return terms.every((term) => name.includes(term));
        })
        .sort((a, b) => {
            const comparison = a.game.name.localeCompare(b.game.name, 'es', {
                sensitivity: 'base',
            });

            return (
                (sort === 'name_desc' ? -comparison : comparison) || a.id - b.id
            );
        });
};

/** Nombre de una opción elegida, con su expansión si la tiene. */
export const voteOptionLabel = (
    candidates: readonly VoteCandidate[],
    candidateId: number | null,
): string | null => {
    const candidate = candidates.find((option) => option.id === candidateId);
    if (!candidate) return null;

    return candidate.expansion
        ? `${candidate.game.name} + ${candidate.expansion.name}`
        : candidate.game.name;
};

/** Puntos que da cada preferencia, en texto. */
export const preferencePointsLabel = (
    poll: ScoringPoll,
    position: 1 | 2 | 3,
): string => {
    const points =
        poll.ranking_slots !== null
            ? Math.max(0, poll.ranking_slots - position + 1)
            : poll.single_choice
              ? 1
              : position === 1
                ? 2
                : position === 2
                  ? 1
                  : 0;

    return `${points} ${points === 1 ? 'punto' : 'puntos'}`;
};

/** Unidad de la clasificación: votos si cada persona vota un juego. */
export const resultUnit = (poll: ScoringPoll, points: number): string =>
    poll.single_choice || poll.ranking_slots === 1
        ? points === 1
            ? 'voto'
            : 'votos'
        : points === 1
          ? 'punto'
          : 'puntos';

/** Voto guardado por posición, para comprobar que no ha cambiado. */
export const storedVote = (
    votes: readonly VoteRecord[],
): Record<number, number> =>
    Object.fromEntries(votes.map((vote) => [vote.position, vote.candidate_id]));

export const savedCandidate = (
    votes: readonly VoteRecord[],
    position: 1 | 2 | 3,
): number | null =>
    votes.find((vote) => vote.position === position)?.candidate_id ?? null;

/** Texto del botón de confirmar según lo que falta por elegir. */
export const voteButtonLabel = (state: {
    processing: boolean;
    canSubmit: boolean;
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
    first: number | null;
    second: number | null;
    third: number | null;
}): string => {
    if (state.processing) return 'Guardando...';
    if (state.canSubmit) {
        return state.needsSecondChoice ? 'Confirmar votos' : 'Confirmar voto';
    }
    if (state.first === null) {
        return state.needsSecondChoice
            ? 'Elige tu 1.ª opción'
            : 'Elige un juego';
    }
    if (state.needsSecondChoice && state.second === null) {
        return 'Elige tu 2.ª opción';
    }
    if (state.needsThirdChoice && state.third === null) {
        return 'Elige tu 3.ª opción';
    }
    return 'Revisa tus elecciones';
};

/** Opción ganadora de una votación cerrada, también si ganó un desempate. */
export const sessionWinnerCandidateId = (
    poll: Pick<VotePoll, 'status' | 'tie_break_outcome' | 'candidates'>,
    results: readonly VoteResult[],
): number | null => {
    if (poll.status !== 'closed') return null;

    const winningResult = results.find((result) => result.is_winner);
    if (winningResult) return winningResult.candidate_id;

    const winningGameId = poll.tie_break_outcome?.winner?.game_id;
    const tieBreakCandidate = poll.candidates.find(
        (candidate) => candidate.game.id === winningGameId,
    );

    return tieBreakCandidate?.id ?? null;
};

/** Juegos de la sesión: al cerrar, el ganador y la clasificación primero. */
export const sortSessionCandidates = (
    poll: Pick<VotePoll, 'status' | 'candidates'>,
    results: readonly VoteResult[],
    winner: number | null,
): VoteCandidate[] => {
    const ranks = new Map(
        results.map((result) => [result.candidate_id, result.rank]),
    );

    return [...poll.candidates].sort((a, b) => {
        if (poll.status === 'closed') {
            const winnerOrder =
                Number(b.id === winner) - Number(a.id === winner);
            if (winnerOrder !== 0) return winnerOrder;

            const aRank = ranks.get(a.id) ?? Number.MAX_SAFE_INTEGER;
            const bRank = ranks.get(b.id) ?? Number.MAX_SAFE_INTEGER;
            if (aRank !== bRank) return aRank - bRank;
        }

        return a.game.name.localeCompare(b.game.name, 'es', {
            sensitivity: 'base',
        });
    });
};

/** Etiqueta de lo que votó la persona en cada juego de la sesión. */
export const myChoiceLabel = (
    votes: readonly VoteRecord[],
    candidateId: number,
    needsSecondChoice: boolean,
): string | null => {
    const position = votes.find(
        (vote) => vote.candidate_id === candidateId,
    )?.position;

    if (position === 1) {
        return needsSecondChoice ? 'Tu primera opción' : '✓ Tu voto';
    }
    if (position === 2) return 'Tu segunda opción';
    if (position === 3) return 'Tu tercera opción';

    return null;
};
