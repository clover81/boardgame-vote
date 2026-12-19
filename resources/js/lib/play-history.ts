import type {
    PlayHistoryGame,
    PlayHistoryPlay,
    PlayHistoryPlayer,
} from '@/types/play-history';
import { normalizeSearchText } from './search-text';

const pageSize = 20;

export function playHistoryPage<T extends { id: number }>(
    plays: readonly T[],
    requested: unknown,
    returnId?: number,
) {
    const total = plays.length;
    const pages = Math.max(1, Math.ceil(total / pageSize));
    const index =
        returnId === undefined
            ? -1
            : plays.findIndex((play) => play.id === returnId);
    const saved =
        typeof requested === 'number' && Number.isSafeInteger(requested)
            ? requested
            : 1;
    const page =
        index < 0
            ? Math.min(pages, Math.max(1, saved))
            : Math.floor(index / pageSize) + 1;
    const start = (page - 1) * pageSize;

    return {
        page,
        pages,
        first: total ? start + 1 : 0,
        last: Math.min(start + pageSize, total),
        items: plays.slice(start, start + pageSize),
    };
}

const playDateFormatter = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

// Las fechas llegan sin hora: se fija el mediodía para no cambiar de día.
export const formatPlayDate = (date: string): string =>
    playDateFormatter.format(new Date(`${date}T12:00:00`));

const byName = (a: { name: string }, b: { name: string }) =>
    a.name.localeCompare(b.name, 'es');

// Juegos presentes en el historial, sin repetir y por nombre.
export function playHistoryGames(
    plays: readonly PlayHistoryPlay[],
): PlayHistoryGame[] {
    const map = new Map<number, PlayHistoryGame>();

    for (const play of plays) {
        map.set(play.game.id, play.game);
    }

    return Array.from(map.values()).sort(byName);
}

// Jugadores presentes en el historial, sin repetir y por nombre.
export function playHistoryPlayers(
    plays: readonly PlayHistoryPlay[],
): PlayHistoryPlayer[] {
    const map = new Map<number, PlayHistoryPlayer>();

    for (const play of plays) {
        for (const player of play.players) {
            map.set(player.id, player);
        }
    }

    return Array.from(map.values()).sort(byName);
}

// Texto en el que busca el historial: juego, expansión, notas, votación
// y participantes.
export const playSearchText = (play: PlayHistoryPlay): string =>
    normalizeSearchText(
        [
            play.game.name,
            play.expansion?.name ?? '',
            play.notes ?? '',
            play.poll?.name ?? '',
            ...play.players.map((player) => player.name),
        ].join(' '),
    );

export function filterPlayHistory<T extends PlayHistoryPlay>(
    plays: readonly T[],
    {
        terms,
        gameId,
        playerId,
        searchText,
    }: {
        terms: readonly string[];
        gameId: number | null;
        playerId: number | null;
        searchText: ReadonlyMap<number, string>;
    },
): readonly T[] {
    if (!terms.length && gameId === null && playerId === null) return plays;

    return plays.filter(
        (play) =>
            (gameId === null || play.game.id === gameId) &&
            (playerId === null ||
                play.players.some((player) => player.id === playerId)) &&
            terms.every((term) => searchText.get(play.id)?.includes(term)),
    );
}
