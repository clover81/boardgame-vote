import { computed, onUnmounted, ref, watch } from 'vue';
import type {
    PollCreateWishlistInterest,
    PollCreateWishlistMatches,
} from '@/types/poll-create';

// Coincidencias de «Me apetece jugar» al preparar una votación: cuántos de
// los participantes elegidos tienen cada juego en su lista compartida. Se
// piden al servidor al cambiar jugadores o colecciones, con una pausa breve
// para no lanzar una petición por cada casilla. Si no hay listas
// compartidas, no hay nada que mostrar y la preparación sigue igual.
export function usePollWishlistMatches(options: {
    playerIds: () => number[];
    collectionIds: () => number[];
}) {
    const sharedLists = ref(0);
    const interestByGame = ref(new Map<number, number>());
    // Hay al menos una respuesta para los participantes y colecciones
    // actuales (mientras llega la nueva, se mantiene la anterior).
    const settled = ref(false);

    const available = computed(() => interestByGame.value.size > 0);

    const wishlistFor = (gameId: number): PollCreateWishlistInterest | null => {
        const interested = interestByGame.value.get(gameId) ?? 0;

        return interested > 0
            ? { interested, shared: sharedLists.value }
            : null;
    };

    const clear = () => {
        sharedLists.value = 0;
        interestByGame.value = new Map();
    };

    let request: AbortController | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;

    const load = async () => {
        request?.abort();
        const playerIds = options.playerIds();
        const collectionIds = options.collectionIds();

        if (playerIds.length < 2 || collectionIds.length === 0) {
            clear();
            settled.value = true;
            return;
        }

        const current = new AbortController();
        request = current;
        const params = new URLSearchParams();
        playerIds.forEach((id) => params.append('player_ids[]', String(id)));
        collectionIds.forEach((id) =>
            params.append('collection_ids[]', String(id)),
        );

        try {
            const response = await fetch(
                `/polls/wishlist-matches?${params.toString()}`,
                {
                    signal: current.signal,
                    headers: { Accept: 'application/json' },
                },
            );
            if (current.signal.aborted) return;

            // Es una ayuda opcional: si falla, simplemente no se muestra.
            if (!response.ok) {
                clear();
                return;
            }

            const data = (await response.json()) as PollCreateWishlistMatches;
            if (current.signal.aborted) return;

            sharedLists.value = data.shared_lists ?? 0;
            interestByGame.value = new Map(
                (data.matches ?? [])
                    .filter((match) => match.interested > 0)
                    .map((match) => [match.game_id, match.interested]),
            );
        } catch {
            if (current.signal.aborted) return;
            clear();
        } finally {
            if (request === current) {
                request = null;
                settled.value = true;
            }
        }
    };

    watch(
        [() => [...options.playerIds()], () => [...options.collectionIds()]],
        () => {
            if (timer !== null) clearTimeout(timer);
            settled.value = false;
            timer = setTimeout(() => {
                timer = null;
                void load();
            }, 250);
        },
        { deep: true, immediate: true },
    );

    onUnmounted(() => {
        if (timer !== null) clearTimeout(timer);
        request?.abort();
    });

    return { available, settled, sharedLists, interestByGame, wishlistFor };
}
