import { gameModeLabels } from './game-catalog';
import type { CatalogGameDetail } from '@/types/catalog-game';

type ModeFields = Pick<
    CatalogGameDetail,
    'game_mode' | 'game_modes' | 'max_players'
>;

// Modalidades que se dibujan como iconos junto al texto.
export const catalogGameModeIcons = (
    game: Pick<CatalogGameDetail, 'game_mode' | 'game_modes'>,
): (string | null)[] =>
    game.game_modes.length ? game.game_modes : [game.game_mode];

export const catalogGameModeText = (game: ModeFields): string => {
    const modes = game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [];

    if (!modes.length) {
        return game.max_players === 1 ? 'Solitario' : 'Sin clasificar';
    }

    return modes.map((mode) => gameModeLabels[mode] ?? mode).join(' · ');
};

export const formatCatalogPlayers = ({
    min_players: min,
    max_players: max,
}: Pick<CatalogGameDetail, 'min_players' | 'max_players'>): string => {
    if (min === null || max === null) return 'Sin datos';

    return min === max ? String(min) : `${min}–${max}`;
};

export const formatCatalogComplexity = (
    complexity: CatalogGameDetail['complexity'],
): string =>
    complexity !== null
        ? Number(complexity).toLocaleString('es-ES', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }) + ' / 5'
        : 'Sin datos';

export const expansionCountLabel = (count: number): string =>
    `${count} ${count === 1 ? 'expansión' : 'expansiones'}`;

// Al volver se conserva la vista filtrada del catálogo, si venía de ella.
export const catalogReturnUrl = (
    basePath: string | undefined,
    token: string,
    pageUrl: string,
): string => {
    const path = basePath ?? `/catalog/${token}`;
    const query = new URLSearchParams(pageUrl.split('?')[1]);

    return query.get('view') === 'filtered' ? `${path}?${query}` : path;
};
