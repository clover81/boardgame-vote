import { reactive } from 'vue';

// «Me apetece jugar». Sin sesión, la lista vive en este dispositivo
// (localStorage); con sesión, en la cuenta. Nunca se mezclan solas: la lista
// del dispositivo solo pasa a la cuenta si la persona lo pide.

export const WISHLIST_STORAGE_KEY = 'clover:me-apetece:v1';
export const WISHLIST_POSTPONED_KEY = 'clover:me-apetece:importar-luego:v1';
export const WISHLIST_DEVICE_NOTICE_KEY = 'clover:me-apetece:aviso:v1';
export const WISHLIST_LOCAL_LIMIT = 500;
export const WISHLIST_IMPORT_LIMIT = 200;

// Solo el identificador del juego y su nombre (para los avisos). Nunca
// tokens del catálogo ni credenciales de invitación.
export interface LocalWishlistItem {
    id: number;
    name: string;
    savedAt: number;
}

export interface WishlistGame {
    id: number;
    name: string;
}

// Datos que envía el servidor en cada página: ids === null significa que no
// hay sesión iniciada y la lista es la del dispositivo.
export interface WishlistContext {
    url: string;
    ids: number[] | null;
}

export interface WishlistImportResult {
    imported: number[];
    rejected: number[];
}

export class WishlistRequestError extends Error {
    readonly status: number;

    constructor(status: number) {
        super(`wishlist request failed (${status})`);
        this.status = status;
    }
}

export interface WishlistTransport {
    send(url: string, method: 'PUT' | 'DELETE'): Promise<void>;
    importIds(url: string, ids: number[]): Promise<WishlistImportResult>;
}

export interface WishlistEvents {
    // El cambio no se ha podido guardar y se ha deshecho.
    failed?: (game: WishlistGame, saved: boolean, status: number) => void;
}

const isGameId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;

// Datos dañados o de otra versión: se conserva lo válido y se descarta el resto.
export const parseLocalWishlist = (raw: string | null): LocalWishlistItem[] => {
    if (!raw) return [];

    let data: unknown;
    try {
        data = JSON.parse(raw);
    } catch {
        return [];
    }

    const items =
        data && typeof data === 'object' && (data as { v?: unknown }).v === 1
            ? (data as { items?: unknown }).items
            : null;
    if (!Array.isArray(items)) return [];

    const seen = new Map<number, LocalWishlistItem>();
    for (const item of items) {
        if (!item || typeof item !== 'object') continue;
        const { id, name, savedAt } = item as Record<string, unknown>;
        if (!isGameId(id) || seen.has(id)) continue;

        seen.set(id, {
            id,
            name: typeof name === 'string' ? name.slice(0, 200) : '',
            savedAt:
                typeof savedAt === 'number' && Number.isFinite(savedAt)
                    ? savedAt
                    : 0,
        });
    }

    return [...seen.values()].slice(-WISHLIST_LOCAL_LIMIT);
};

export const serializeLocalWishlist = (items: LocalWishlistItem[]): string =>
    JSON.stringify({ v: 1, items: items.slice(-WISHLIST_LOCAL_LIMIT) });

export const parsePostponedImport = (raw: string | null): number[] => {
    try {
        const data: unknown = JSON.parse(raw ?? 'null');
        return Array.isArray(data) ? data.filter(isGameId) : [];
    } catch {
        return [];
    }
};

interface WishlistState {
    // null: aún no se ha leído el almacenamiento (p. ej. al renderizar en el servidor).
    local: Map<number, LocalWishlistItem> | null;
    storageAvailable: boolean;
    context: WishlistContext | null;
    userId: number | null;
    base: Set<number>;
    // Cambios hechos en esta visita. Las páginas recuperadas del historial
    // traen datos antiguos; estos valores mandan sobre ellos.
    overrides: Map<number, boolean>;
    confirmed: Map<number, boolean>;
    pending: Set<number>;
    postponed: number[];
}

export interface WishlistStoreOptions {
    storage: () => Storage | null;
    transport: WishlistTransport;
    events?: WishlistEvents;
    now?: () => number;
}

export type WishlistStore = ReturnType<typeof createWishlistStore>;

export const createWishlistStore = ({
    storage,
    transport,
    events = {},
    now = Date.now,
}: WishlistStoreOptions) => {
    const state = reactive<WishlistState>({
        local: null,
        storageAvailable: true,
        context: null,
        userId: null,
        base: new Set(),
        overrides: new Map(),
        confirmed: new Map(),
        pending: new Set(),
        postponed: [],
    });
    const running = new Set<number>();
    const games = new Map<number, WishlistGame>();

    const read = (key: string): string | null => {
        try {
            return storage()?.getItem(key) ?? null;
        } catch {
            state.storageAvailable = false;
            return null;
        }
    };

    const write = (key: string, value: string): boolean => {
        try {
            const target = storage();
            if (!target) throw new Error('storage unavailable');
            target.setItem(key, value);
            return true;
        } catch {
            state.storageAvailable = false;
            return false;
        }
    };

    const loadLocal = () => {
        if (state.local !== null) return;
        state.local = new Map(
            parseLocalWishlist(read(WISHLIST_STORAGE_KEY)).map((item) => [
                item.id,
                item,
            ]),
        );
        state.postponed = parsePostponedImport(read(WISHLIST_POSTPONED_KEY));
    };

    const localItems = (): LocalWishlistItem[] => [
        ...(state.local?.values() ?? []),
    ];

    // Si no se puede escribir, la lista sigue en memoria mientras dure la página.
    const persistLocal = () =>
        write(WISHLIST_STORAGE_KEY, serializeLocalWishlist(localItems()));

    // Cambios hechos en otra pestaña.
    const syncFromStorage = (key: string | null, value: string | null) => {
        if (state.local === null) return;
        if (key === null || key === WISHLIST_STORAGE_KEY) {
            const raw = key === null ? read(WISHLIST_STORAGE_KEY) : value;
            state.local = new Map(
                parseLocalWishlist(raw).map((item) => [item.id, item]),
            );
        }
        if (key === null || key === WISHLIST_POSTPONED_KEY) {
            state.postponed = parsePostponedImport(
                key === null ? read(WISHLIST_POSTPONED_KEY) : value,
            );
        }
    };

    const activate = (
        context: WishlistContext | null,
        userId: number | null,
    ) => {
        state.context = context;
        const account = context?.ids == null ? null : userId;

        // Otra cuenta o sin sesión: nada de la cuenta anterior queda en memoria.
        if (account !== state.userId) {
            state.userId = account;
            state.overrides = new Map();
            state.confirmed = new Map();
            state.pending = new Set();
            running.clear();
        }

        state.base = new Set(context?.ids ?? []);
    };

    const isServer = () => state.context?.ids != null && state.userId !== null;

    const isSaved = (id: number): boolean =>
        isServer()
            ? (state.overrides.get(id) ?? state.base.has(id))
            : (state.local?.has(id) ?? false);

    const confirmedValue = (id: number) =>
        state.confirmed.get(id) ?? state.base.has(id);

    // Una petición por juego cada vez; si se pulsa varias veces mientras
    // tanto, al terminar se envía solo el último estado. Así las respuestas
    // nunca llegan desordenadas.
    const syncGame = async (id: number, url: string, userId: number) => {
        if (running.has(id)) return;
        running.add(id);
        state.pending.add(id);

        try {
            for (;;) {
                if (state.userId !== userId) return;
                const wanted = state.overrides.get(id);
                const current = confirmedValue(id);
                if (wanted === undefined || wanted === current) return;

                try {
                    await transport.send(
                        `${url}/${id}`,
                        wanted ? 'PUT' : 'DELETE',
                    );
                    if (state.userId !== userId) return;
                    state.confirmed.set(id, wanted);
                } catch (error) {
                    if (state.userId !== userId) return;
                    state.overrides.set(id, current);
                    events.failed?.(
                        games.get(id) ?? { id, name: '' },
                        wanted,
                        error instanceof WishlistRequestError
                            ? error.status
                            : 0,
                    );
                    return;
                }
            }
        } finally {
            running.delete(id);
            if (state.userId === userId) state.pending.delete(id);
        }
    };

    // Devuelve true la primera vez que se guarda algo solo en este dispositivo.
    const setSaved = (game: WishlistGame, saved: boolean): boolean => {
        games.set(game.id, { id: game.id, name: game.name });

        if (isServer()) {
            const { url } = state.context as WishlistContext;
            state.overrides.set(game.id, saved);
            void syncGame(game.id, url, state.userId as number);
            return false;
        }

        loadLocal();
        const local = state.local as Map<number, LocalWishlistItem>;
        if (saved === local.has(game.id)) return false;

        if (saved) {
            local.set(game.id, {
                id: game.id,
                name: game.name.slice(0, 200),
                savedAt: now(),
            });
        } else {
            local.delete(game.id);
        }
        persistLocal();

        if (!saved || read(WISHLIST_DEVICE_NOTICE_KEY) !== null) return false;
        write(WISHLIST_DEVICE_NOTICE_KEY, '1');
        return true;
    };

    const toggle = (game: WishlistGame): boolean => {
        const saved = !isSaved(game.id);
        setSaved(game, saved);
        return saved;
    };

    // Juegos de este dispositivo que se podrían pasar a la cuenta aquí.
    const importCandidates = (visibleIds: Iterable<number>): number[] => {
        if (!isServer() || state.local === null) return [];
        const visible = new Set(visibleIds);

        return localItems()
            .map((item) => item.id)
            .filter((id) => visible.has(id));
    };

    const shouldOfferImport = (visibleIds: Iterable<number>): boolean => {
        const postponed = new Set(state.postponed);

        return importCandidates(visibleIds).some(
            (id) => !isSaved(id) && !postponed.has(id),
        );
    };

    // Recordar qué juegos se han dejado para luego: no se vuelve a preguntar
    // hasta que se guarden otros en el dispositivo.
    const postponeImport = (visibleIds: Iterable<number>) => {
        state.postponed = [
            ...new Set([...state.postponed, ...importCandidates(visibleIds)]),
        ];
        write(WISHLIST_POSTPONED_KEY, JSON.stringify(state.postponed));
    };

    // Solo se borran del dispositivo los juegos que la cuenta ha aceptado.
    const importLocal = async (
        visibleIds: Iterable<number>,
    ): Promise<WishlistImportResult> => {
        const ids = importCandidates(visibleIds).slice(
            0,
            WISHLIST_IMPORT_LIMIT,
        );
        const context = state.context;
        const userId = state.userId;
        if (!ids.length || !context || userId === null) {
            return { imported: [], rejected: [] };
        }

        const result = await transport.importIds(context.url, ids);
        if (state.userId !== userId) return result;

        // Releer por si otra pestaña ha cambiado la lista mientras tanto.
        syncFromStorage(WISHLIST_STORAGE_KEY, read(WISHLIST_STORAGE_KEY));
        for (const id of result.imported) {
            state.local?.delete(id);
            state.confirmed.set(id, true);
            state.overrides.set(id, true);
        }
        persistLocal();

        // Los rechazados siguen en el dispositivo, sin volver a preguntar aquí.
        if (result.rejected.length) {
            state.postponed = [
                ...new Set([...state.postponed, ...result.rejected]),
            ];
            write(WISHLIST_POSTPONED_KEY, JSON.stringify(state.postponed));
        }

        return result;
    };

    return {
        state,
        loadLocal,
        syncFromStorage,
        activate,
        isServer,
        isSaved,
        isPending: (id: number) => state.pending.has(id),
        setSaved,
        toggle,
        localCount: () => state.local?.size ?? 0,
        importCandidates,
        shouldOfferImport,
        postponeImport,
        importLocal,
    };
};
