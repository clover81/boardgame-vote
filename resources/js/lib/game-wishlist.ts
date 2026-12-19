import { reactive } from 'vue';

// «Me apetece jugar». Sin sesión, la lista vive en este dispositivo
// (localStorage); con sesión, en la cuenta. Nunca se mezclan solas: la lista
// del dispositivo solo pasa a la cuenta si la persona lo pide.

export const WISHLIST_STORAGE_KEY = 'clover:me-apetece:v1';
export const WISHLIST_POSTPONED_KEY = 'clover:me-apetece:importar-luego:v1';
export const WISHLIST_DEVICE_NOTICE_KEY = 'clover:me-apetece:aviso:v1';
// Máximo de juegos en la lista del dispositivo: al llegar se avisa y no se
// añaden más; nunca se descartan juegos ya guardados.
export const WISHLIST_LOCAL_LIMIT = 500;
// Juegos por petición al pasar la lista a la cuenta (el mismo límite que
// acepta el servidor). Las listas más largas se envían en varios lotes.
export const WISHLIST_IMPORT_BATCH = 200;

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
// hay sesión iniciada y la lista es la del dispositivo. «at» es el momento
// del servidor (µs) en que se leyeron.
export interface WishlistContext {
    url: string;
    ids: number[] | null;
    at?: number;
}

export interface WishlistImportResult {
    imported: number[];
    rejected: number[];
    // Juegos que no se han llegado a enviar porque falló un lote.
    remaining: number[];
}

export class WishlistRequestError extends Error {
    readonly status: number;

    constructor(status: number) {
        super(`wishlist request failed (${status})`);
        this.status = status;
    }
}

// Falló un lote de la importación: los anteriores sí se guardaron.
export class WishlistImportError extends Error {
    readonly result: WishlistImportResult;
    readonly status: number;

    constructor(result: WishlistImportResult, status: number) {
        super('wishlist import interrupted');
        this.result = result;
        this.status = status;
    }
}

// La sesión ha cambiado mientras se importaba: el resultado ya no es de esta
// cuenta y no se debe anunciar nada.
export class WishlistImportCancelledError extends Error {
    constructor() {
        super('wishlist import cancelled');
    }
}

/**
 * Qué anunciar al terminar una importación. Solo se da por terminada si se
 * ha enviado todo; si la sesión ha cambiado entretanto, no se anuncia nada.
 */
export type WishlistImportOutcome =
    | { kind: 'done'; imported: number }
    | { kind: 'message'; text: string }
    | { kind: 'ignored' };

const gamesLabel = (count: number) =>
    count === 1 ? '1 juego' : `${count} juegos`;

export const wishlistImportOutcome = (
    outcome: { result: WishlistImportResult } | { error: unknown },
    sameSession: boolean,
): WishlistImportOutcome => {
    const partial =
        'result' in outcome
            ? outcome.result
            : outcome.error instanceof WishlistImportError
              ? outcome.error.result
              : null;
    if (
        !sameSession ||
        ('error' in outcome &&
            outcome.error instanceof WishlistImportCancelledError)
    )
        return { kind: 'ignored' };

    if (!partial)
        return {
            kind: 'message',
            text: 'No se ha podido añadir. Tu lista sigue en este dispositivo; vuelve a intentarlo.',
        };

    const { imported, rejected, remaining } = partial;
    if (remaining.length || 'error' in outcome)
        return {
            kind: 'message',
            text: imported.length
                ? `Añadidos a tu cuenta: ${gamesLabel(imported.length)}. Faltan ${gamesLabel(remaining.length)}, que siguen en este dispositivo: vuelve a intentarlo.`
                : 'No se ha podido añadir. Tu lista sigue en este dispositivo; vuelve a intentarlo.',
        };
    if (rejected.length) {
        const one = rejected.length === 1;
        return {
            kind: 'message',
            text: `Añadidos a tu cuenta: ${gamesLabel(imported.length)}. ${gamesLabel(rejected.length)} ya no ${one ? 'está disponible' : 'están disponibles'} aquí y ${one ? 'sigue' : 'siguen'} en este dispositivo.`,
        };
    }

    return { kind: 'done', imported: imported.length };
};

export interface WishlistRequest {
    // Cuenta que la página cree tener: el servidor rechaza si no coincide.
    account: number;
    signal: AbortSignal;
}

export interface WishlistTransport {
    send(
        url: string,
        method: 'PUT' | 'DELETE',
        request: WishlistRequest,
    ): Promise<{ at?: number }>;
    importIds(
        url: string,
        ids: number[],
        request: WishlistRequest,
    ): Promise<{ imported: number[]; rejected: number[]; at?: number }>;
}

export interface WishlistEvents {
    // El cambio no se ha podido guardar y se ha deshecho.
    failed?: (game: WishlistGame, saved: boolean, status: number) => void;
}

export type WishlistSaveOutcome =
    | 'saved'
    | 'first-on-device'
    | 'device-full'
    | 'unchanged';

const isGameId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;

// Datos dañados o de otra versión: se conserva lo válido y se descarta el
// resto. Nunca se recorta una lista válida, aunque supere el límite.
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

    return [...seen.values()];
};

export const serializeLocalWishlist = (items: LocalWishlistItem[]): string =>
    JSON.stringify({ v: 1, items });

export const parsePostponedImport = (raw: string | null): number[] => {
    try {
        const data: unknown = JSON.parse(raw ?? 'null');
        return Array.isArray(data) ? data.filter(isGameId) : [];
    } catch {
        return [];
    }
};

interface Known {
    saved: boolean;
    at: number;
}

interface WishlistState {
    // null: aún no se ha leído el almacenamiento (p. ej. al renderizar en el servidor).
    local: Map<number, LocalWishlistItem> | null;
    storageAvailable: boolean;
    context: WishlistContext | null;
    userId: number | null;
    // Lo último que se sabe del servidor de cada juego, con su momento.
    known: Map<number, Known>;
    // Última intención de la persona que aún no está confirmada.
    wanted: Map<number, boolean>;
    pending: Set<number>;
    importing: boolean;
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
        known: new Map(),
        wanted: new Map(),
        pending: new Set(),
        importing: false,
        postponed: [],
    });

    // Cada cuenta (y cada vuelta a una cuenta) es una generación nueva: lo
    // que responda el servidor para una generación anterior se descarta.
    let generation = 0;
    let controller = new AbortController();
    const running = new Map<number, Promise<void>>();
    // Peticiones sueltas que están en la red ahora mismo.
    const sending = new Set<Promise<unknown>>();
    // Dirección del contexto de la última intención de cada juego.
    const intentUrl = new Map<number, string>();
    const games = new Map<number, WishlistGame>();
    // Revisión de cada intención: cada clic (o importación) es una operación
    // nueva y solo la última decide qué se muestra.
    let revision = 0;
    const intentRevision = new Map<number, number>();
    // Mientras se importa no se envían cambios sueltos, y al revés.
    let gate: Promise<void> | null = null;

    // undefined: no se ha podido leer (no es lo mismo que no haber nada).
    const readRaw = (key: string): string | null | undefined => {
        try {
            const target = storage();
            if (!target) throw new Error('storage unavailable');
            return target.getItem(key);
        } catch {
            state.storageAvailable = false;
            return undefined;
        }
    };

    const read = (key: string): string | null => readRaw(key) ?? null;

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

    const readLocal = () =>
        new Map(
            parseLocalWishlist(read(WISHLIST_STORAGE_KEY)).map((item) => [
                item.id,
                item,
            ]),
        );

    const loadLocal = () => {
        if (state.local !== null) return;
        state.local = readLocal();
        state.postponed = parsePostponedImport(read(WISHLIST_POSTPONED_KEY));
    };

    const localItems = (): LocalWishlistItem[] => [
        ...(state.local?.values() ?? []),
    ];

    // Si no se puede escribir, la lista sigue en memoria mientras dure la página.
    const persistLocal = () =>
        write(WISHLIST_STORAGE_KEY, serializeLocalWishlist(localItems()));

    const savePostponed = () =>
        write(WISHLIST_POSTPONED_KEY, JSON.stringify(state.postponed));

    // Cambios hechos en otra pestaña. Si no se puede leer el almacenamiento,
    // se conserva lo que hay en memoria: nunca se sustituye por una lista vacía.
    const syncFromStorage = (key: string | null, value: string | null) => {
        if (state.local === null) return;
        if (key === null || key === WISHLIST_STORAGE_KEY) {
            const raw = key === null ? readRaw(WISHLIST_STORAGE_KEY) : value;
            if (raw !== undefined)
                state.local = new Map(
                    parseLocalWishlist(raw).map((item) => [item.id, item]),
                );
        }
        if (key === null || key === WISHLIST_POSTPONED_KEY) {
            const raw = key === null ? readRaw(WISHLIST_POSTPONED_KEY) : value;
            if (raw !== undefined) state.postponed = parsePostponedImport(raw);
        }
    };

    const isBusy = (id: number) => running.has(id) || state.pending.has(id);

    // Datos más recientes que los que ya se conocen; nunca al revés.
    const learn = (id: number, saved: boolean, at: number) => {
        const current = state.known.get(id);
        if (current && current.at > at) return;
        state.known.set(id, { saved, at });
    };

    const forgetIntent = (id: number, rev: number | undefined) => {
        if (intentRevision.get(id) !== rev) return false;
        state.wanted.delete(id);
        intentRevision.delete(id);
        return true;
    };

    const resetAccount = (account: number | null) => {
        generation++;
        controller.abort();
        controller = new AbortController();
        running.clear();
        sending.clear();
        intentUrl.clear();
        intentRevision.clear();
        gate = null;
        state.userId = account;
        state.known = new Map();
        state.wanted = new Map();
        state.pending = new Set();
        state.importing = false;
    };

    /**
     * Página nueva o recuperada del historial. Los datos del servidor solo
     * sustituyen a lo conocido si son más recientes; los juegos con cambios
     * pendientes conservan la intención de la persona.
     */
    const activate = (
        context: WishlistContext | null,
        userId: number | null,
        visibleIds: Iterable<number> = [],
    ) => {
        state.context = context;

        // Otra cuenta o sin sesión: nada de la cuenta anterior queda en memoria.
        // Una página sin contexto (p. ej. una quedada cuyo catálogo aún no se
        // ha cargado) no es un cambio de cuenta: los cambios en curso siguen.
        if (userId !== state.userId) resetAccount(userId);
        if (userId === null || !context?.ids) return;

        const saved = new Set(context.ids);
        const at = context.at ?? 0;
        for (const id of new Set([...visibleIds, ...saved])) {
            learn(id, saved.has(id), at);
            if (!isBusy(id) && state.wanted.get(id) === saved.has(id))
                forgetIntent(id, intentRevision.get(id));
        }
    };

    const isServer = () => state.context?.ids != null && state.userId !== null;

    const confirmedValue = (id: number) => state.known.get(id)?.saved ?? false;

    const isSaved = (id: number): boolean =>
        isServer()
            ? (state.wanted.get(id) ?? confirmedValue(id))
            : (state.local?.has(id) ?? false);

    const statusOf = (error: unknown) =>
        error instanceof WishlistRequestError ? error.status : 0;

    // Una petición por juego cada vez; si se pulsa varias veces mientras
    // tanto, al terminar se envía solo el último estado. Así las respuestas
    // nunca llegan desordenadas. Cada envío usa el contexto de la última
    // intención.
    const syncGame = (id: number) => {
        const existing = running.get(id);
        if (existing) return existing;
        const ownGeneration = generation;
        const account = state.userId as number;
        const { signal } = controller;
        state.pending.add(id);

        // Si no hay nada que enviar, la tarea acaba antes de existir: nunca
        // debe quedarse registrada como en curso.
        let self: Promise<void> | null = null;
        let done = false;
        const task: Promise<void> = (async () => {
            try {
                for (;;) {
                    while (gate) await gate;
                    if (generation !== ownGeneration) return;

                    const wanted = state.wanted.get(id);
                    const rev = intentRevision.get(id);
                    const current = confirmedValue(id);
                    if (wanted === undefined) return;
                    if (wanted === current) {
                        forgetIntent(id, rev);
                        return;
                    }

                    const url = intentUrl.get(id) ?? state.context?.url;
                    if (!url) return;

                    const request = transport.send(
                        `${url}/${id}`,
                        wanted ? 'PUT' : 'DELETE',
                        { account, signal },
                    );
                    sending.add(request);
                    try {
                        const response = await request;
                        if (generation !== ownGeneration) return;
                        // La respuesta solo cuenta con su propia marca: una
                        // lectura posterior del servidor sigue prevaleciendo.
                        if (response.at === undefined)
                            state.known.set(id, {
                                saved: wanted,
                                at: state.known.get(id)?.at ?? 0,
                            });
                        else learn(id, wanted, response.at);
                        // Sin una intención posterior, se muestra lo confirmado.
                        if (forgetIntent(id, rev)) return;
                    } catch (error) {
                        if (generation !== ownGeneration) return;
                        // Si después se ha pedido otra cosa, se envía eso.
                        if (!forgetIntent(id, rev)) continue;
                        // Se deshace: vuelve a mostrarse lo confirmado.
                        events.failed?.(
                            games.get(id) ?? { id, name: '' },
                            wanted,
                            statusOf(error),
                        );
                        return;
                    } finally {
                        sending.delete(request);
                    }
                }
            } finally {
                done = true;
                if (
                    generation === ownGeneration &&
                    (self === null || running.get(id) === self)
                ) {
                    running.delete(id);
                    state.pending.delete(id);
                }
            }
        })();

        if (!done) {
            self = task;
            running.set(id, task);
        }
        return task;
    };

    const setSaved = (
        game: WishlistGame,
        saved: boolean,
    ): WishlistSaveOutcome => {
        games.set(game.id, { id: game.id, name: game.name });

        if (isServer()) {
            const { url } = state.context as WishlistContext;
            intentUrl.set(game.id, url);
            intentRevision.set(game.id, ++revision);
            state.wanted.set(game.id, saved);
            void syncGame(game.id);
            return 'saved';
        }

        loadLocal();
        const local = state.local as Map<number, LocalWishlistItem>;
        if (saved === local.has(game.id)) return 'unchanged';

        if (saved) {
            if (local.size >= WISHLIST_LOCAL_LIMIT) return 'device-full';
            local.set(game.id, {
                id: game.id,
                name: game.name.slice(0, 200),
                savedAt: now(),
            });
        } else {
            local.delete(game.id);
        }
        persistLocal();

        if (!saved || read(WISHLIST_DEVICE_NOTICE_KEY) !== null) return 'saved';
        write(WISHLIST_DEVICE_NOTICE_KEY, '1');
        return 'first-on-device';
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
        if (state.importing) return true;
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
        savePostponed();
    };

    /**
     * Pasar la lista del dispositivo a la cuenta, por lotes. Primero terminan
     * los cambios en curso y, mientras dura, los nuevos esperan; al acabar,
     * se envía lo que se haya pedido entretanto: gana la última intención.
     * Solo se borran del dispositivo los juegos que la cuenta ha aceptado.
     */
    const importLocal = async (
        visibleIds: Iterable<number>,
        onProgress?: (done: number, total: number) => void,
    ): Promise<WishlistImportResult> => {
        const ids = importCandidates(visibleIds);
        const context = state.context;
        const account = state.userId;
        if (!ids.length || !context || account === null || gate) {
            return { imported: [], rejected: [], remaining: ids };
        }

        const ownGeneration = generation;
        // Lo pedido antes de importar queda superado por la importación; lo
        // pedido durante ella, no.
        const startRevision = revision;
        const { signal } = controller;
        const result: WishlistImportResult = {
            imported: [],
            rejected: [],
            remaining: [...ids],
        };
        let failure: unknown = null;
        let release = () => {};
        gate = new Promise<void>((resolve) => (release = resolve));
        state.importing = true;

        try {
            // Esperar solo a lo que ya está en la red: los demás cambios
            // quedan a la espera de esta importación.
            await Promise.allSettled(sending);

            for (let i = 0; i < ids.length; i += WISHLIST_IMPORT_BATCH) {
                const batch = ids.slice(i, i + WISHLIST_IMPORT_BATCH);
                let response;
                try {
                    response = await transport.importIds(context.url, batch, {
                        account,
                        signal,
                    });
                } catch (error) {
                    failure = error;
                    break;
                }
                if (generation !== ownGeneration) break;

                // Releer por si otra pestaña ha cambiado la lista mientras
                // tanto (si no se puede leer, se sigue con la de memoria).
                const raw = readRaw(WISHLIST_STORAGE_KEY);
                if (raw !== undefined)
                    syncFromStorage(WISHLIST_STORAGE_KEY, raw);
                for (const id of response.imported) {
                    state.local?.delete(id);
                    learn(id, true, response.at ?? 0);
                    const rev = intentRevision.get(id);
                    if (rev !== undefined && rev <= startRevision)
                        forgetIntent(id, rev);
                }
                persistLocal();

                result.imported.push(...response.imported);
                result.rejected.push(...response.rejected);
                const sent = new Set(batch);
                result.remaining = result.remaining.filter(
                    (id) => !sent.has(id),
                );
                onProgress?.(ids.length - result.remaining.length, ids.length);
            }
        } finally {
            if (generation === ownGeneration) {
                gate = null;
                state.importing = false;
            }
            release();
        }

        if (generation !== ownGeneration)
            throw new WishlistImportCancelledError();

        // Los rechazados siguen en el dispositivo, sin volver a preguntar aquí.
        if (result.rejected.length) {
            state.postponed = [
                ...new Set([...state.postponed, ...result.rejected]),
            ];
            savePostponed();
        }

        // Cambios pedidos durante la importación (p. ej. quitar uno que se
        // estaba importando): se envían ahora, con el resultado ya conocido.
        for (const id of state.wanted.keys()) void syncGame(id);

        if (failure !== null) {
            throw new WishlistImportError(result, statusOf(failure));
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
        toggle: (game: WishlistGame) => setSaved(game, !isSaved(game.id)),
        localCount: () => state.local?.size ?? 0,
        importCandidates,
        shouldOfferImport,
        postponeImport,
        importLocal,
    };
};
