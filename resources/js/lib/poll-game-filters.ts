interface FilterableGame {
    name: string;
    complexity: string | number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    game_modes: string[] | null;
    game_mode: string | null;
}

const normalize = (text: string): string =>
    text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('es');

export const gameSearchTerms = (text: string): string[] =>
    normalize(text).split(/\s+/).filter(Boolean);

export const matchesPollGameFilters = (
    game: FilterableGame,
    {
        terms,
        difficulty,
        duration,
        mode,
    }: { terms: string[]; difficulty: string; duration: string; mode: string },
): boolean => {
    if (terms.length) {
        const name = normalize(game.name);
        if (!terms.every((term) => name.includes(term))) return false;
    }

    if (difficulty !== 'all') {
        const complexity = Number(game.complexity);
        if (!Number.isFinite(complexity) || complexity <= 0) return false;
        const band =
            complexity <= 2 ? 'easy' : complexity <= 3 ? 'medium' : 'hard';
        if (difficulty !== band) return false;
    }

    if (duration !== 'all') {
        const minutes = Number(game.max_playtime ?? game.min_playtime);
        if (
            !Number.isFinite(minutes) ||
            minutes <= 0 ||
            minutes > Number(duration)
        )
            return false;
    }

    const modes = game.game_modes ?? (game.game_mode ? [game.game_mode] : []);
    return (
        mode === 'all' ||
        (mode === 'unknown' ? modes.length === 0 : modes.includes(mode))
    );
};
