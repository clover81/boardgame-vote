import { slotName, slotSuffixPattern } from './session-slots';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
    pendingTieBreakMessage,
} from './poll-tiebreak';
import type {
    PollExpansion,
    PollResult,
    PollTieBreakOutcome,
} from '@/types/poll';

export interface ShareablePoll {
    name: string;
    session_position: 1 | 2 | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;
    tie_break_outcome: PollTieBreakOutcome | null;
    candidates: {
        id: number;
        game: { id: number };
        expansion: PollExpansion | null;
    }[];
}

const gameWithExpansion = (
    gameName: string,
    expansion: PollExpansion | null,
): string => (expansion ? `${gameName} + ${expansion.name}` : gameName);

/**
 * Resultado de una votación listo para compartir por WhatsApp: ganador (o
 * empate, desempate o sorteo), el resto de juegos con sus puntos y, si
 * existe, el enlace público a los resultados.
 */
export function pollResultShareText(
    poll: ShareablePoll,
    allResults: readonly PollResult[],
    link: string | null,
): string {
    const results = allResults.filter((result) => result.points > 0);
    const winner = results.find((result) => result.is_winner);
    const finalWinner = poll.tie_break_outcome?.winner ?? null;
    const tied = results.filter((result) => result.is_top_tie);
    const finalists = drawFinalists(
        allResults,
        poll.tie_break_outcome?.draw_game_ids,
    );
    const secondPreferenceTieBreak = getSecondPreferenceTieBreak(
        allResults,
        poll.scoring_version,
    );

    const candidateName = (result: PollResult) =>
        gameWithExpansion(
            result.game.name,
            poll.candidates.find(
                (candidate) => candidate.id === result.candidate_id,
            )?.expansion ?? null,
        );

    const score = (points: number, compact = false) => {
        const unit =
            poll.single_choice || poll.ranking_slots === 1
                ? points === 1
                    ? 'voto'
                    : 'votos'
                : points === 1
                  ? 'punto'
                  : compact
                    ? 'pts'
                    : 'puntos';

        return `${points}\u00A0${unit}`;
    };

    if (!results.length) return 'La votación terminó sin votos.';

    const sessionLabel = poll.session_position
        ? slotName(poll.session_position)
        : null;

    const cleanName = sessionLabel
        ? poll.name.replace(slotSuffixPattern, '').trim()
        : poll.name.trim();

    const lines = [`🎲 *${cleanName}*`];
    if (sessionLabel) lines.push(sessionLabel);
    lines.push('');

    if (winner) {
        lines.push(`🏆 *${candidateName(winner)}* · ${score(winner.points)}`);
        if (secondPreferenceTieBreak) {
            lines.push(
                `🥈 Desempate por segundas opciones: ${secondPreferenceTieBreak.winnerSecondVotes} frente a ${secondPreferenceTieBreak.nextBestSecondVotes}.`,
            );
        }
    } else if (finalWinner) {
        const expansion =
            poll.candidates.find(
                (candidate) => candidate.game.id === finalWinner.game_id,
            )?.expansion ?? null;
        const winnerName = gameWithExpansion(finalWinner.game_name, expansion);
        const unit = finalWinner.votes === 1 ? 'voto' : 'votos';
        if (finalWinner.method === 'draw') {
            lines.push(
                `🎲 *${winnerName}* es el ganador definitivo por sorteo, tras un nuevo empate en el desempate (${finalWinner.votes} ${unit}).`,
            );
        } else {
            lines.push(
                `🏆 *${winnerName}* gana el desempate con *${finalWinner.votes} ${unit}*.`,
            );
        }
        if (tied.length > 1) {
            const names = tied.map(candidateName).join(' y ');
            lines.push(`🤝 Empate en la votación original: ${names}.`);
        }
    } else if (finalists) {
        lines.push(`🎲 Finalistas del sorteo · ${finalists}`);
    } else if (tied.length > 1) {
        const names = tied.map(candidateName).join(' y ');
        lines.push(`🤝 *Empate con ${score(tied[0].points)}:* ${names}`);
        if (poll.tie_break_outcome) {
            lines.push(pendingTieBreakMessage(poll.tie_break_outcome));
        }
    }

    for (const result of results) {
        if (result === winner || result.is_top_tie) continue;
        lines.push(
            `${result.rank}.º\u00A0·\u00A0${score(result.points, true)} — ${candidateName(result)}`,
        );
    }

    if (link) {
        lines.push(
            '',
            '🎬 Resultados y tutoriales en este enlace:',
            link,
            '¡Échales un vistazo antes de la partida!',
        );
    }

    return lines.join('\n');
}
