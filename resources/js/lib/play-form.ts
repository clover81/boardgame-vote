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
