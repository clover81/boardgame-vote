import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    createWishlistStore,
    WishlistRequestError,
    type WishlistContext,
    type WishlistGame,
    type WishlistStore,
} from '@/lib/game-wishlist';

const xsrfToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const request = async (url: string, method: string, body?: unknown) => {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new WishlistRequestError(response.status);
    return response;
};

const failureMessage = (status: number): string => {
    if (status === 401 || status === 419)
        return 'Tu sesión ha caducado. Recarga la página para seguir.';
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
            send: async (url, method) => {
                await request(url, method);
            },
            importIds: async (url, ids) =>
                (await request(url, 'POST', { game_ids: ids })).json(),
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
) {
    const wishlist = wishlistStore();
    const page = usePage();
    const userId = computed(() => page.props.auth?.user?.id ?? null);

    watch(
        [context, userId],
        ([current, user]) => wishlist.activate(current ?? null, user),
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
        const firstOnDevice = wishlist.setSaved(game, saved);
        const local = !wishlist.isServer();

        if (local && !wishlist.state.storageAvailable && !warnedStorage) {
            warnedStorage = true;
            toast.warning('No se puede guardar en este dispositivo.', {
                description:
                    'Tu lista se mantendrá mientras no cierres esta página.',
            });
            return;
        }

        if (firstOnDevice) {
            toast.success(`${game.name} está en «Me apetece jugar».`, {
                description:
                    'Se guarda en este dispositivo. Si inicias sesión, podrás pasarla a tu cuenta.',
            });
            return;
        }

        if (!saved && undo) {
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
    const finished = ref(false);
    const count = computed(
        () =>
            wishlist
                .importCandidates(visibleIds())
                .filter((id) => !wishlist.isSaved(id)).length,
    );
    const show = computed(
        () =>
            finished.value === false &&
            (busy.value ||
                message.value !== '' ||
                wishlist.shouldOfferImport(visibleIds())),
    );

    const accept = async () => {
        if (busy.value) return;
        busy.value = true;
        message.value = '';
        try {
            const { imported, rejected } =
                await wishlist.importLocal(visibleIds());
            if (rejected.length) {
                message.value = `Se ${imported.length === 1 ? 'ha' : 'han'} añadido ${imported.length}. ${rejected.length} ya no ${rejected.length === 1 ? 'está disponible' : 'están disponibles'} aquí y ${rejected.length === 1 ? 'sigue' : 'siguen'} en este dispositivo.`;
            } else {
                finished.value = true;
                toast.success(
                    `${imported.length === 1 ? 'Añadido' : `Añadidos ${imported.length} juegos`} a «Me apetece jugar» en tu cuenta.`,
                );
            }
        } catch {
            message.value =
                'No se ha podido añadir. Tu lista sigue en este dispositivo; vuelve a intentarlo.';
        } finally {
            busy.value = false;
        }
    };

    const postpone = () => {
        wishlist.postponeImport(visibleIds());
        message.value = '';
        finished.value = true;
    };

    return { show, count, busy, message, accept, postpone };
}
