import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    createWishlistStore,
    WISHLIST_LOCAL_LIMIT,
    WishlistImportError,
    WishlistRequestError,
    type WishlistContext,
    type WishlistGame,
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

    const games = (count: number) =>
        count === 1 ? '1 juego' : `${count} juegos`;

    const accept = async () => {
        if (busy.value) return;
        busy.value = true;
        message.value = '';
        progress.value = '';
        try {
            const { imported, rejected } = await wishlist.importLocal(
                visibleIds(),
                (done, total) => {
                    // Solo con varios lotes tiene sentido contar.
                    if (done < total)
                        progress.value = `Añadiendo ${done} de ${total}…`;
                },
            );
            if (rejected.length) {
                message.value = `Añadidos a tu cuenta: ${games(imported.length)}. ${games(rejected.length)} ya no ${rejected.length === 1 ? 'está disponible' : 'están disponibles'} aquí y ${rejected.length === 1 ? 'sigue' : 'siguen'} en este dispositivo.`;
            } else {
                finished.value = true;
                toast.success(
                    `${imported.length === 1 ? 'Añadido' : `Añadidos ${imported.length} juegos`} a «Me apetece jugar» en tu cuenta.`,
                );
            }
        } catch (error) {
            // Nunca se da por terminado si queda algo por enviar.
            const partial =
                error instanceof WishlistImportError ? error.result : null;
            message.value =
                partial && partial.imported.length
                    ? `Añadidos a tu cuenta: ${games(partial.imported.length)}. Faltan ${games(partial.remaining.length)}, que siguen en este dispositivo: vuelve a intentarlo.`
                    : 'No se ha podido añadir. Tu lista sigue en este dispositivo; vuelve a intentarlo.';
        } finally {
            busy.value = false;
            progress.value = '';
        }
    };

    const postpone = () => {
        wishlist.postponeImport(visibleIds());
        message.value = '';
        finished.value = true;
    };

    return { show, count, busy, message, progress, accept, postpone };
}
