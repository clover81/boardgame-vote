import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    createWishlistStore,
    WISHLIST_LOCAL_LIMIT,
    wishlistImportOutcome,
    WishlistRequestError,
    type WishlistContext,
    type WishlistGame,
    type WishlistImportOutcome,
    type WishlistRequest,
    type WishlistStore,
} from '@/lib/game-wishlist';

const xsrfToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const request = async (
    url: string,
    method: string,
    { account, signal }: WishlistRequest,
    body?: unknown,
) => {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            // Si la sesión ya es de otra cuenta, el servidor lo rechaza.
            'X-Clover-Account': String(account),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new WishlistRequestError(response.status);
    return response.json();
};

const failureMessage = (status: number): string => {
    if (status === 401 || status === 419)
        return 'Tu sesión ha caducado. Recarga la página para seguir.';
    if (status === 409)
        return 'Has cambiado de cuenta en otra pestaña. Recarga la página.';
    if (status === 404) return 'Este juego ya no está disponible aquí.';
    if (status === 429)
        return 'Demasiados cambios seguidos. Espera un momento.';
    return 'No se ha podido guardar el cambio. Comprueba la conexión.';
};

let store: WishlistStore | null = null;
let listeners = 0;
let warnedStorage = false;

const onStorage = (event: StorageEvent) => {
    if (event.storageArea === window.localStorage)
        store?.syncFromStorage(event.key, event.newValue);
};

const wishlistStore = (): WishlistStore =>
    (store ??= createWishlistStore({
        storage: () =>
            typeof window === 'undefined' ? null : window.localStorage,
        transport: {
            send: (url, method, options) => request(url, method, options),
            importIds: (url, ids, options) =>
                request(url, 'POST', options, { game_ids: ids }),
        },
        events: {
            failed: (game, saved, status) => {
                // Sin respuesta, el servidor pudo guardarlo igualmente.
                if (status === 0) {
                    toast.error(
                        game.name
                            ? `No hemos podido confirmar el cambio en ${game.name}.`
                            : 'No hemos podido confirmar el cambio.',
                        {
                            description:
                                'Comprueba tu conexión antes de volver a intentarlo.',
                        },
                    );
                    return;
                }
                toast.error(
                    game.name
                        ? `${saved ? 'No se ha guardado' : 'No se ha quitado'} ${game.name}.`
                        : 'No se ha podido guardar el cambio.',
                    { description: failureMessage(status) },
                );
            },
        },
    }));

/**
 * Estado compartido de «Me apetece jugar» para la página actual. Todas las
 * páginas usan el mismo almacén, así que la ficha y el catálogo coinciden.
 */
export function useGameWishlist(
    context: () => WishlistContext | null | undefined,
    // Juegos que muestra la página: sus datos del servidor se tienen en cuenta.
    visibleIds: () => Iterable<number> = () => [],
) {
    const wishlist = wishlistStore();
    const page = usePage();
    const userId = computed(() => page.props.auth?.user?.id ?? null);

    watch(
        [context, userId],
        ([current, user]) =>
            wishlist.activate(current ?? null, user, visibleIds()),
        { immediate: true },
    );

    onMounted(() => {
        wishlist.loadLocal();
        if (listeners++ === 0) window.addEventListener('storage', onStorage);
    });
    onBeforeUnmount(() => {
        if (--listeners === 0) window.removeEventListener('storage', onStorage);
    });

    const setSaved = (game: WishlistGame, saved: boolean, undo = true) => {
        const outcome = wishlist.setSaved(game, saved);
        const local = !wishlist.isServer();

        if (outcome === 'device-full') {
            toast.warning('Tu lista de este dispositivo está llena.', {
                description: `Caben ${WISHLIST_LOCAL_LIMIT} juegos. Quita alguno o inicia sesión para guardarlos en tu cuenta.`,
            });
            return;
        }

        if (local && !wishlist.state.storageAvailable && !warnedStorage) {
            warnedStorage = true;
            toast.warning('No se puede guardar en este dispositivo.', {
                description:
                    'Tu lista se mantendrá mientras no cierres esta página.',
            });
            return;
        }

        if (outcome === 'first-on-device') {
            toast.success(`${game.name} está en «Me apetece jugar».`, {
                description:
                    'Se guarda en este dispositivo. Si inicias sesión, podrás pasarla a tu cuenta.',
            });
            return;
        }

        if (!saved && undo && outcome !== 'unchanged') {
            toast(`${game.name} ya no está en «Me apetece jugar».`, {
                action: {
                    label: 'Deshacer',
                    onClick: () => setSaved(game, true, false),
                },
            });
        }
    };

    return {
        state: wishlist.state,
        isSaved: wishlist.isSaved,
        isPending: wishlist.isPending,
        isServer: wishlist.isServer,
        setSaved,
        toggle: (game: WishlistGame) =>
            setSaved(game, !wishlist.isSaved(game.id)),
        // Cuántos de estos juegos están en la lista.
        countSaved: (ids: Iterable<number>) => {
            let count = 0;
            for (const id of ids) if (wishlist.isSaved(id)) count++;
            return count;
        },
        importCandidates: wishlist.importCandidates,
        shouldOfferImport: wishlist.shouldOfferImport,
        postponeImport: wishlist.postponeImport,
        importLocal: wishlist.importLocal,
    };
}

/**
 * Oferta de pasar a la cuenta la lista del dispositivo, limitada a los juegos
 * que se ven en esta página.
 */
export function useWishlistImportOffer(
    wishlist: ReturnType<typeof useGameWishlist>,
    visibleIds: () => number[],
) {
    const busy = ref(false);
    const message = ref('');
    const progress = ref('');
    const finished = ref(false);
    const count = computed(
        () =>
            wishlist
                .importCandidates(visibleIds())
                .filter((id) => !wishlist.isSaved(id)).length,
    );
    const show = computed(
        () =>
            busy.value ||
            message.value !== '' ||
            (!finished.value && wishlist.shouldOfferImport(visibleIds())),
    );

    const page = usePage();
    const account = () => page.props.auth?.user?.id ?? null;

    const accept = async () => {
        if (busy.value) return;
        busy.value = true;
        message.value = '';
        progress.value = '';
        // Nada de lo que responda una sesión anterior se anuncia en esta.
        const startedBy = account();
        let outcome: WishlistImportOutcome;
        try {
            const result = await wishlist.importLocal(
                visibleIds(),
                (done, total) => {
                    // Solo con varios lotes tiene sentido contar.
                    if (done < total && account() === startedBy)
                        progress.value = `Añadiendo ${done} de ${total}…`;
                },
            );
            outcome = wishlistImportOutcome(
                { result },
                account() === startedBy,
            );
        } catch (error) {
            outcome = wishlistImportOutcome({ error }, account() === startedBy);
        } finally {
            busy.value = false;
            progress.value = '';
        }

        if (outcome.kind === 'message') {
            message.value = outcome.text;
        } else if (outcome.kind === 'done') {
            finished.value = true;
            toast.success(
                `${outcome.imported === 1 ? 'Añadido' : `Añadidos ${outcome.imported} juegos`} a «Me apetece jugar» en tu cuenta.`,
            );
        }
    };

    const postpone = () => {
        wishlist.postponeImport(visibleIds());
        message.value = '';
        finished.value = true;
    };

    return { show, count, busy, message, progress, accept, postpone };
}
