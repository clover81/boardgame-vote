// Intro en el buscador no envía el formulario (salvo al componer texto).
export const preventSearchSubmit = (event: KeyboardEvent) => {
    if (!event.isComposing) {
        event.preventDefault();
    }
};

// Juegos de las colecciones que no estaban en la votación.
export const pollOtherGames = <T extends { id: number }>(
    games: readonly T[],
    candidates: readonly { game: { id: number } }[],
): T[] => {
    const candidateIds = new Set(
        candidates.map((candidate) => candidate.game.id),
    );

    return games.filter((game) => !candidateIds.has(game.id));
};

/** Cuántos juegos recientes se muestran arriba al registrar una partida. */
export const RECENT_PICKER_GAMES = 6;

interface PlayedGame {
    id: number;
    last_played_on?: string | null;
}

/**
 * Los últimos juegos jugados primero (del más reciente al más antiguo) y
 * después el resto en el orden recibido, que es alfabético.
 */
export const recentFirst = <T extends PlayedGame>(
    games: readonly T[],
    limit = RECENT_PICKER_GAMES,
): { recent: T[]; rest: T[] } => {
    const recent = games
        .filter((game) => game.last_played_on)
        .toSorted((a, b) =>
            (b.last_played_on ?? '').localeCompare(a.last_played_on ?? ''),
        )
        .slice(0, limit);
    const recentIds = new Set(recent.map((game) => game.id));

    return {
        recent,
        rest: games.filter((game) => !recentIds.has(game.id)),
    };
};

/** «Última: 20 dic · 2 partidas» o «Sin partidas». */
export const lastPlayedLabel = (game: {
    last_played_on?: string | null;
    plays_count?: number;
}): string | null => {
    if (game.plays_count === undefined) return null;
    if (!game.last_played_on || game.plays_count === 0) return 'Sin partidas';

    const [year, month, day] = game.last_played_on.split('-').map(Number);
    const date = new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
    }).format(new Date(year, month - 1, day));
    const count =
        game.plays_count === 1 ? '1 partida' : `${game.plays_count} partidas`;

    return `Última: ${date.replace('.', '')} · ${count}`;
};

/**
 * Fecha corta de una sesión en el selector de la partida («20 dic»), con
 * el año si no es el actual («20 dic 2025»).
 */
export const playMeetupDate = (date: string, today: string): string =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        ...(date.slice(0, 4) === today.slice(0, 4) ? {} : { year: 'numeric' }),
    }).format(new Date(`${date}T12:00:00`));
