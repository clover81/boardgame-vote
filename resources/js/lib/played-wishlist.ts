// «¿Ya lo jugasteis?»: tras jugar en una quedada, ofrecer quitar esos juegos
// de «Me apetece jugar». «Mantener» se recuerda en el dispositivo para no
// volver a preguntar por el mismo juego.

export const PLAYED_KEPT_KEY = 'clover:me-apetece:ya-jugados:v1';
export const PLAYED_KEPT_LIMIT = 200;

interface PlayedGame {
    id: number;
    name: string;
    image_url: string | null;
}

/**
 * Juegos jugados que siguen en la lista y por los que aún no se ha
 * respondido «Mantener», sin repetir y en el orden de las partidas.
 */
export const playedGamesToOffer = (
    plays: { game: PlayedGame }[],
    playedIds: readonly number[],
    isSaved: (id: number) => boolean,
    kept: readonly number[],
): PlayedGame[] => {
    const seen = new Set<number>();

    return plays
        .map((play) => play.game)
        .filter((game) => {
            if (seen.has(game.id)) return false;
            seen.add(game.id);

            return (
                playedIds.includes(game.id) &&
                isSaved(game.id) &&
                !kept.includes(game.id)
            );
        });
};

export const parseKeptIds = (raw: string | null): number[] => {
    try {
        const value: unknown = JSON.parse(raw ?? '[]');

        return Array.isArray(value)
            ? value.filter((id): id is number => Number.isInteger(id) && id > 0)
            : [];
    } catch {
        return [];
    }
};

// Los más recientes al final; los más antiguos se olvidan al llegar al límite.
export const rememberKept = (kept: readonly number[], id: number): number[] =>
    [...kept.filter((keptId) => keptId !== id), id].slice(-PLAYED_KEPT_LIMIT);
