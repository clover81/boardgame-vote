/** Botones de jugadores ideales: al menos 8, hasta 20, y nunca menos que los marcados. */
export const gameIdealPlayerNumbers = (
    maxPlayers: number | string | null,
    idealCounts: number[],
): number[] => {
    const limit = Math.min(
        20,
        Math.max(8, Number(maxPlayers) || 0, ...idealCounts),
    );

    return Array.from({ length: limit }, (_, index) => index + 1);
};

/** Jugadores ideales fuera del rango de jugadores (o fuera de 1-20). */
export const invalidIdealPlayerCounts = (
    minPlayers: number | string | null,
    maxPlayers: number | string | null,
    idealCounts: number[],
): number[] => {
    const min = Number(minPlayers);
    const max = Number(maxPlayers);

    const validRange =
        Number.isInteger(min) &&
        Number.isInteger(max) &&
        min >= 1 &&
        max >= min;

    return idealCounts.filter(
        (number) =>
            !Number.isInteger(number) ||
            number < 1 ||
            number > 20 ||
            (validRange && (number < min || number > max)),
    );
};

export const gameExpansionNotice = (count: number): string =>
    count === 1
        ? 'Se conservará 1 expansión sin el juego base.'
        : `Se conservarán ${count} expansiones sin el juego base.`;

export interface GameEditNavigation {
    /** Destino de «← Volver…». */
    backHref: string;
    /** Dirección a la que se guarda, con el origen para volver después. */
    updateUrl: string;
    /** «?back=…» de la lista de juegos, para quitar de colecciones o borrar. */
    listReturnQuery: string;
}

export const gameEditNavigation = (
    pageUrl: string,
    gameId: number,
    pollReturn: string | null,
    returnPlayerId: number | null,
): GameEditNavigation => {
    const params = new URLSearchParams(pageUrl.split('?')[1]);
    const source = params.get('from');
    const back = params.get('back');
    const backToGames = back?.startsWith('/games?') ? back : '/games';
    const listReturnQuery = `?back=${encodeURIComponent(backToGames)}`;

    const path = `/games/${gameId}`;
    const updateUrl = pollReturn
        ? `${path}?poll_return=${encodeURIComponent(pollReturn)}`
        : returnPlayerId
          ? `${path}?player_return=${returnPlayerId}`
          : source === 'history' || source === 'statistics'
            ? `${path}?from=${source}`
            : `${path}${listReturnQuery}`;

    // Abierta desde la ficha: vuelve a la ficha, con su mismo origen.
    const backHref =
        params.get('desde') === 'ficha'
            ? updateUrl
            : pollReturn
              ? pollReturn
              : returnPlayerId
                ? `/players/${returnPlayerId}`
                : source === 'history'
                  ? '/plays'
                  : source === 'statistics'
                    ? '/statistics'
                    : backToGames;

    return { backHref, updateUrl, listReturnQuery };
};
