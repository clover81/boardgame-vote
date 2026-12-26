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
    const ownList = ref(false);
    const interestByGame = ref(new Map<number, number>());
    // Hay al menos una respuesta para los participantes y colecciones
    // actuales (mientras llega la nueva, se mantiene la anterior).
    const settled = ref(false);

    const available = computed(() => interestByGame.value.size > 0);

    // Mientras se calcula la consulta nueva, las cifras anteriores no
    // corresponden a los participantes actuales: no se muestran (el orden
    // elegido se mantiene con ellas hasta la respuesta).
    const wishlistFor = (gameId: number): PollCreateWishlistInterest | null => {
        if (!settled.value) return null;

        const interested = interestByGame.value.get(gameId) ?? 0;

        return interested > 0
            ? { interested, shared: sharedLists.value, own: ownList.value }
            : null;
    };

    const clear = () => {
        sharedLists.value = 0;
        ownList.value = false;
        interestByGame.value = new Map();
    };

    let request: AbortController | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;
    // Cada cambio de participantes o colecciones abre una generación nueva:
    // una respuesta de una generación anterior nunca se aplica.
    let generation = 0;

    const load = async (current: number) => {
        const playerIds = options.playerIds();
        const collectionIds = options.collectionIds();

        if (playerIds.length < 2 || collectionIds.length === 0) {
            clear();
            settled.value = true;
            return;
        }

        const controller = new AbortController();
        request = controller;
        const params = new URLSearchParams();
        playerIds.forEach((id) => params.append('player_ids[]', String(id)));
        collectionIds.forEach((id) =>
            params.append('collection_ids[]', String(id)),
        );
        const stale = () => controller.signal.aborted || current !== generation;

        try {
            const response = await fetch(
                `/polls/wishlist-matches?${params.toString()}`,
                {
                    signal: controller.signal,
                    headers: { Accept: 'application/json' },
                },
            );
            if (stale()) return;

            // Es una ayuda opcional: si falla, simplemente no se muestra.
            if (!response.ok) {
                clear();
                return;
            }

            const data = (await response.json()) as PollCreateWishlistMatches;
            if (stale()) return;

            sharedLists.value = data.shared_lists ?? 0;
            ownList.value = data.own_list === true;
            interestByGame.value = new Map(
                (data.matches ?? [])
                    .filter((match) => match.interested > 0)
                    .map((match) => [match.game_id, match.interested]),
            );
        } catch {
            if (stale()) return;
            clear();
        } finally {
            if (current === generation) {
                request = null;
                settled.value = true;
            }
        }
    };

    watch(
        [() => [...options.playerIds()], () => [...options.collectionIds()]],
        () => {
            // La consulta anterior se cancela ya, sin esperar a la pausa.
            generation += 1;
            request?.abort();
            request = null;
            if (timer !== null) clearTimeout(timer);
            settled.value = false;
            const current = generation;
            timer = setTimeout(() => {
                timer = null;
                void load(current);
            }, 250);
        },
        { deep: true, immediate: true },
    );

    onUnmounted(() => {
        generation += 1;
        if (timer !== null) clearTimeout(timer);
        request?.abort();
    });

    return {
        available,
        settled,
        sharedLists,
        ownList,
        interestByGame,
        wishlistFor,
    };
}
