// Reglas del formulario para crear una votación.

export interface PollReadinessIssue {
    key: string;
    href: string;
    message: string;
}

interface CompatibleGame {
    collection_ids: number[];
    ideal_player_counts: number[];
    min_players: number;
    max_players: number;
}

// Preferencias que se proponen según candidatos y participantes.
export const suggestedRankingSlots = (
    candidates: number,
    participants: number,
): number => {
    if (candidates <= 2) return 1;
    if (
        (candidates >= 5 && participants >= 5) ||
        (candidates >= 6 && participants >= 4)
    )
        return 3;
    return 2;
};

// Nunca más preferencias que candidatos menos uno, y como mucho tres.
export const maximumRankingSlots = (candidates: number): number =>
    Math.max(1, Math.min(3, candidates - 1));

export const rankingDescription = (slots: number): string => {
    switch (slots) {
        case 1:
            return 'Una preferencia: 1 punto.';
        case 2:
            return 'Dos preferencias: 2 y 1 puntos.';
        default:
            return 'Tres preferencias: 3, 2 y 1 puntos.';
    }
};

// Juegos de las colecciones elegidas. Un juego en dos colecciones aparece
// una sola vez porque la lista de juegos no tiene duplicados.
export const gamesInCollections = <T extends CompatibleGame>(
    games: T[],
    collectionIds: number[],
): T[] => {
    if (collectionIds.length === 0) {
        return [];
    }

    return games.filter((game) =>
        game.collection_ids.some((collectionId) =>
            collectionIds.includes(collectionId),
        ),
    );
};

// Añade, por cada juego que no esté ya en las colecciones elegidas, la
// primera colección que lo contiene, para que pueda ser candidato.
export const collectionIdsIncludingGames = (
    currentIds: number[],
    games: { collection_ids: number[] }[],
    collections: { id: number }[],
): number[] => {
    const ids = [...currentIds];

    for (const game of games) {
        if (game.collection_ids.some((id) => ids.includes(id))) continue;

        const collection = collections.find((item) =>
            game.collection_ids.includes(item.id),
        );
        if (collection) ids.push(collection.id);
    }

    return ids;
};

const supportsPlayers = (game: CompatibleGame, playerCount: number) =>
    playerCount >= game.min_players && playerCount <= game.max_players;

// Juegos ideales para ese número de jugadores.
export const idealGamesFor = <T extends CompatibleGame>(
    games: T[],
    playerCount: number,
): T[] => {
    if (playerCount === 0) {
        return [];
    }

    return games.filter(
        (game) =>
            game.ideal_player_counts.includes(playerCount) &&
            supportsPlayers(game, playerCount),
    );
};

// Juegos que lo admiten sin ser ideales.
export const otherCompatibleGamesFor = <T extends CompatibleGame>(
    games: T[],
    playerCount: number,
): T[] => {
    if (playerCount === 0) {
        return [];
    }

    return games.filter(
        (game) =>
            !game.ideal_player_counts.includes(playerCount) &&
            supportsPlayers(game, playerCount),
    );
};

// Explica qué impide crear la votación.
export const pollReadinessIssues = (state: {
    name: string;
    collectionCount: number;
    playerCount: number;
    candidateCount: number;
    unavailableCount: number;
}): PollReadinessIssue[] => {
    const issues: PollReadinessIssue[] = [];

    if (!state.name.trim()) {
        issues.push({
            key: 'name',
            href: '#poll-name',
            message: 'Escribe el nombre de la votación.',
        });
    }

    if (state.collectionCount === 0) {
        issues.push({
            key: 'collections',
            href: '#poll-collections',
            message: 'Selecciona al menos una colección.',
        });
    }

    if (state.playerCount < 2) {
        issues.push({
            key: 'players',
            href: '#poll-players',
            message: 'Selecciona al menos 2 jugadores.',
        });
    }

    if (
        state.collectionCount > 0 &&
        state.playerCount >= 2 &&
        state.candidateCount === 0
    ) {
        issues.push({
            key: 'candidates',
            href: '#poll-candidates',
            message: 'Añade al menos un juego candidato.',
        });
    }

    if (
        state.collectionCount > 0 &&
        state.playerCount >= 2 &&
        state.unavailableCount > 0
    ) {
        issues.push({
            key: 'incompatible',
            href: '#poll-candidates',
            message:
                'Revisa los juegos candidatos que ya no son compatibles con los jugadores o colecciones seleccionados.',
        });
    }

    return issues;
};
