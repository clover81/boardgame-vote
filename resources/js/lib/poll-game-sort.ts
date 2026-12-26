import type {
    PollCreateGame,
    PollCreateGameSort,
    PollCreateGroupRecommendation,
} from '@/types/poll-create';

type SortableGame = Pick<
    PollCreateGame,
    'id' | 'name' | 'total_plays' | 'last_played_at'
>;

// Orden de los juegos al preparar una votación.
export const sortPollCreateGames = <T extends SortableGame>(
    games: T[],
    sort: PollCreateGameSort,
    recommendations: Map<number, Pick<PollCreateGroupRecommendation, 'rank'>>,
    // Interesados por juego según las listas «Me apetece jugar» compartidas.
    wishlist: Map<number, number> = new Map(),
): T[] => {
    const result = [...games];

    if (sort === 'wishlist') {
        return result.sort(
            (a, b) =>
                (wishlist.get(b.id) ?? 0) - (wishlist.get(a.id) ?? 0) ||
                a.name.localeCompare(b.name, 'es'),
        );
    }

    if (sort === 'group_history') {
        return result.sort((a, b) => {
            const aRecommendation = recommendations.get(a.id);
            const bRecommendation = recommendations.get(b.id);

            // Los juegos sin recomendación quedan al final.
            const aRank = aRecommendation?.rank ?? 999999;
            const bRank = bRecommendation?.rank ?? 999999;

            if (aRank !== bRank) {
                return aRank - bRank;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    if (sort === 'name') {
        return result.sort((a, b) => a.name.localeCompare(b.name, 'es'));
    }

    if (sort === 'never_first') {
        return result.sort((a, b) => {
            if (a.total_plays === 0 && b.total_plays !== 0) {
                return -1;
            }

            if (a.total_plays !== 0 && b.total_plays === 0) {
                return 1;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    if (sort === 'longest_unplayed') {
        return result.sort((a, b) => {
            if (!a.last_played_at && !b.last_played_at) {
                return a.name.localeCompare(b.name, 'es');
            }

            if (!a.last_played_at) {
                return -1;
            }

            if (!b.last_played_at) {
                return 1;
            }

            return (
                new Date(a.last_played_at).getTime() -
                new Date(b.last_played_at).getTime()
            );
        });
    }

    if (sort === 'most_played') {
        return result.sort((a, b) => {
            if (b.total_plays !== a.total_plays) {
                return b.total_plays - a.total_plays;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    return result.sort((a, b) => {
        if (a.total_plays !== b.total_plays) {
            return a.total_plays - b.total_plays;
        }

        return a.name.localeCompare(b.name, 'es');
    });
};

// Texto bajo cada juego con la sugerencia del grupo.
export const pollGroupRecommendationText = (
    recommendation: PollCreateGroupRecommendation | undefined,
): string => {
    if (!recommendation) {
        return '';
    }

    if (recommendation.familiar_players === 0) {
        return 'Sin partidas registradas con estos jugadores.';
    }

    if (recommendation.group_plays === 0) {
        const players = recommendation.familiar_players;
        const groupSize = recommendation.selected_players;

        return players === 1
            ? `Lo ha jugado 1 de ${groupSize}. El grupo aún no lo ha jugado junto.`
            : `Lo han jugado ${players} de ${groupSize}. El grupo aún no lo ha jugado junto.`;
    }

    return `Este grupo lo ha jugado ${recommendation.group_plays} ${recommendation.group_plays === 1 ? 'vez' : 'veces'}.`;
};

// Lo que dice la marca de «Me apetece jugar» de cada juego. Habla de listas
// compartidas, no de participantes: sin lista no significa sin interés.
export const pollWishlistInterestText = (interest: {
    interested: number;
    shared: number;
}): string =>
    interest.shared === 1
        ? 'Está en la lista «Me apetece jugar» del único participante que la comparte.'
        : `Está en la lista «Me apetece jugar» de ${interest.interested} de los ${interest.shared} participantes que la comparten.`;
