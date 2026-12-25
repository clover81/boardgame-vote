/**
 * Propuestas de juegos en una sesión: cuántos proponen cada juego (solo el
 * número, sin nombres) y qué juegos de «Me apetece» se pueden proponer.
 */

export interface ProposalState {
    // Invitados que lo proponen según el servidor (incluye la propuesta
    // guardada de quien mira).
    total: number;
    // Quien mira lo tiene guardado como propuesta.
    savedByMe: boolean;
    // Quien mira lo tiene marcado ahora (puede estar sin guardar).
    selectedByMe: boolean;
}

/** Texto del juego, o null si nadie lo propone. Sigue al borrador al momento. */
export const proposalLabel = ({
    total,
    savedByMe,
    selectedByMe,
}: ProposalState): string | null => {
    const others = Math.max(0, total - (savedByMe ? 1 : 0));

    if (selectedByMe) return others ? `Tú y ${others} más` : 'Lo propones tú';
    if (!others) return null;

    return `${others} lo ${others === 1 ? 'propone' : 'proponen'}`;
};

/** Juegos de «Me apetece» que aún no están entre los propuestos. */
export const wishlistToPropose = (
    ids: Iterable<number>,
    isSaved: (id: number) => boolean,
    selected: readonly number[],
): number[] => {
    const chosen = new Set(selected);
    return [...new Set(ids)].filter((id) => isSaved(id) && !chosen.has(id));
};

/** Los favoritos compatibles primero, sin modificar la lista ni seleccionarlos. */
export function prioritizeWishlist<T extends { id: number }>(
    games: readonly T[],
    isSaved: (id: number) => boolean,
    savedOnly: boolean,
): T[] {
    const favorites: T[] = [];
    const others: T[] = [];
    for (const game of games) {
        if (isSaved(game.id)) favorites.push(game);
        else if (!savedOnly) others.push(game);
    }
    return [...favorites, ...others];
}

/** Jugadores posibles: de los ya confirmados a todos los que aún pueden venir. */
export type PlayerRange = { min: number; max: number };

/**
 * El juego admite a ese número de jugadores (0 = cualquiera) y, si se pide,
 * es uno de sus números ideales. Con un rango basta con que admita alguno.
 */
export function fitsPlayerCount(
    game: {
        min_players: number | null;
        max_players: number | null;
        ideal_player_counts: number[];
    },
    count: number | PlayerRange,
    idealOnly: boolean,
) {
    const range =
        typeof count === 'number' ? { min: count, max: count } : count;
    if (!range.max) return true;
    if (game.min_players === null || game.max_players === null) return false;
    const low = Math.max(range.min, game.min_players);
    const high = Math.min(range.max, game.max_players);
    return (
        low <= high &&
        (!idealOnly ||
            game.ideal_player_counts.some((n) => n >= low && n <= high))
    );
}
