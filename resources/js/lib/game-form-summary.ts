import { gameModeLabels } from './game-catalog';

export interface GameDetailsSummaryInput {
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: number | null;
    game_modes: string[];
    image_url: string;
}

const range = (min: number | null, max: number | null): string | null => {
    if (min === null && max === null) return null;
    if (min === null || max === null || min === max) return `${min ?? max}`;

    return `${min}–${max}`;
};

/*
 * Resumen de «Más detalles» en Añadir juego, para ver de un vistazo lo que
 * se ha rellenado (a mano o desde BoardGameGeek) sin abrir la sección.
 */
export const gameDetailsSummary = (form: GameDetailsSummaryInput): string => {
    const players = range(form.min_players, form.max_players);
    const playtime = range(form.min_playtime, form.max_playtime);
    const parts = [
        players
            ? `${players} ${players === '1' ? 'jugador' : 'jugadores'}`
            : null,
        playtime ? `${playtime} min` : null,
        form.complexity !== null
            ? `Dificultad ${form.complexity.toLocaleString('es-ES', { maximumFractionDigits: 2 })}`
            : null,
        ...form.game_modes.map((mode) => gameModeLabels[mode] ?? mode),
        form.image_url.trim() ? 'Con portada' : null,
    ].filter((part): part is string => part !== null);

    return parts.length
        ? parts.join(' · ')
        : 'Jugadores, duración, dificultad, portada y enlaces';
};
