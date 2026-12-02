import type { GroupView } from '@/types/group-statistics';

export const groupHref = (path: string, view?: GroupView): string =>
    view?.preview_player_id != null
        ? `${path}?preview_player_id=${view.preview_player_id}`
        : path;
