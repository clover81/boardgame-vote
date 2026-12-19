import { playerNameColor } from '@/lib/player-colors';
import type { VoteGame } from '@/types/vote';

export const formatPlayerRange = ({
    min_players: min,
    max_players: max,
}: Pick<VoteGame, 'min_players' | 'max_players'>): string =>
    min === max ? String(min) : `${min}–${max}`;

export const formatPlaytime = ({
    min_playtime: min,
    max_playtime: max,
}: Pick<VoteGame, 'min_playtime' | 'max_playtime'>): string => {
    if (min && max && min !== max) return `${min}–${max} min`;
    return `${min || max} min`;
};

export { externalUrl, tutorialUrl } from '@/lib/external-links';

// La votación pública usa siempre fondo claro, aunque la aplicación esté en modo oscuro.
// Evitamos que las variantes dark: conviertan los nombres de colores en tonos pálidos.
export const publicPlayerNameColor = (
    name: string,
    savedColor?: string | null,
): string =>
    playerNameColor(name, savedColor)
        .split(/\s+/)
        .filter((className) => !className.startsWith('dark:'))
        .join(' ');

export const gameModesFor = (game: VoteGame): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [game.max_players === 1 ? 'solo' : 'unclassified'];

export const gameModeLabel = (game: VoteGame): string => {
    const labels: Record<string, string> = {
        competitive: 'Competitivo',
        cooperative: 'Cooperativo',
        semi_cooperative: 'Semicooperativo',
        solo: 'Solitario',
        unclassified: 'Sin clasificar',
    };

    return gameModesFor(game)
        .map((mode) => labels[mode] ?? mode)
        .join(' · ');
};

/*
|--------------------------------------------------------------------------
| Fecha
|--------------------------------------------------------------------------
*/

export const formatDate = (date: string | null): string => {
    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};
