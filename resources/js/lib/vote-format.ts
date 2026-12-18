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

// Admitir únicamente enlaces web externos válidos.
export const externalUrl = (url: string | null): string | undefined => {
    if (!url) return undefined;

    try {
        const parsed = new URL(url);

        return ['http:', 'https:'].includes(parsed.protocol)
            ? parsed.href
            : undefined;
    } catch {
        return undefined;
    }
};

// Si no hay tutorial guardado, enlazamos a una búsqueda de YouTube,
// identificada claramente como búsqueda, nunca como vídeo verificado.
export const tutorialUrl = (
    game: Pick<VoteGame, 'name' | 'youtube_url'>,
): string =>
    externalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;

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
